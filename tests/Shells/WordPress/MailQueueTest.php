<?php

// SPDX-License-Identifier: Apache-2.0
// SPDX-FileCopyrightText: 2026 MIDDAG

declare(strict_types=1);

/**
 * middag-io/demo-standalone — standalone proof harness for the MIDDAG OSS stack.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Demo\Helpdesk\Tests\Shells\WordPress;

use ActionScheduler;
use ActionScheduler_Action;
use ActionScheduler_Store;
use Middag\Demo\Helpdesk\Command\MailNewTicketCommand;
use Middag\Demo\Helpdesk\Shell\WordPress\Kernel;
use Middag\WordPress\Database\WpTableNames;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WP_REST_Request;
use wpdb;

/**
 * The new-ticket mail on WordPress, as MailFailureTest proves it on the
 * standalone target: a ticket created through the plugin's REST route
 * answers 201 and leaves MailNewTicketCommand as a pending Action Scheduler
 * action of the plugin's group, and the request calls wp_mail() never, so a site without a working mail transport cannot fail the ticket
 * creation. The action runs later, on the site's queue runner.
 *
 * Runs with tests/Shells/WordPress/phpunit.xml on a site with the plugin
 * active, never in the root suite.
 *
 * @internal
 */
#[CoversNothing]
final class MailQueueTest extends TestCase
{
    private int $mails = 0;

    private int $ticket = 0;

    /** @var list<int> */
    private array $actions = [];

    private int $previousUser = 0;

    protected function setUp(): void
    {
        $this->previousUser = get_current_user_id();
        add_filter('pre_wp_mail', [$this, 'countMail'], \PHP_INT_MIN);
    }

    protected function tearDown(): void
    {
        remove_filter('pre_wp_mail', [$this, 'countMail'], \PHP_INT_MIN);

        foreach ($this->actions as $id) {
            ActionScheduler::store()->delete_action((string) $id);
        }

        if ($this->ticket > 0) {
            $this->wpdb()->delete((new WpTableNames($this->wpdb(), Kernel::TABLE_PREFIX))->physical('tickets'), ['id' => $this->ticket]);
        }

        wp_set_current_user($this->previousUser);
    }

    /**
     * Counts every wp_mail() call and lets the filters that follow decide.
     */
    public function countMail(mixed $short): mixed
    {
        ++$this->mails;

        return $short;
    }

    #[Test]
    public function aNewTicketQueuesTheMailAndSendsNothing(): void
    {
        wp_set_current_user(1);
        $request = new WP_REST_Request('POST', '/' . Kernel::COMPONENT . '/v1/api/tickets');
        $request->set_header('Accept', 'application/json');
        $request->set_header('X-WP-Nonce', wp_create_nonce('wp_rest'));
        $request->set_body_params(['subject' => 'Mail queued ' . bin2hex(random_bytes(4)), 'customer_id' => '1', 'priority' => 'normal', 'channel' => 'web']);

        $response = rest_do_request($request);
        $data = $response->get_data();
        self::assertSame(201, $response->get_status(), (string) json_encode($data));
        $this->ticket = \is_array($data) ? (int) ($data['id'] ?? 0) : 0;
        self::assertGreaterThan(0, $this->ticket);

        $queued = $this->queuedForTicket();
        $this->actions = array_keys($queued);
        $mails = array_filter($queued, static fn (array $message): bool => $message['type'] === MailNewTicketCommand::class);

        self::assertCount(1, $mails, 'one MailNewTicketCommand waits in Action Scheduler');
        self::assertSame(['ticketId' => $this->ticket], array_values($mails)[0]['payload']);
        self::assertSame(0, $this->mails, 'the request never calls wp_mail()');
    }

    /**
     * The pending actions of the plugin's group whose message names the
     * ticket, by action id: its command class and its payload.
     *
     * @return array<int, array{type: string, payload: array<mixed>}>
     */
    private function queuedForTicket(): array
    {
        $ids = as_get_scheduled_actions(['group' => Kernel::COMPONENT, 'status' => ActionScheduler_Store::STATUS_PENDING, 'per_page' => -1], 'ids');
        $found = [];

        foreach ((array) $ids as $id) {
            $action = ActionScheduler::store()->fetch_action((string) $id);
            $argument = $action instanceof ActionScheduler_Action ? ($action->get_args()[0] ?? null) : null;
            $payload = \is_array($argument) ? json_decode((string) ($argument['body'] ?? ''), true) : null;

            if (\is_array($payload) && ($payload['ticketId'] ?? null) === $this->ticket) {
                $found[(int) $id] = ['type' => (string) ($argument['headers']['type'] ?? ''), 'payload' => $payload];
            }
        }

        return $found;
    }

    private function wpdb(): wpdb
    {
        global $wpdb;
        self::assertInstanceOf(wpdb::class, $wpdb);

        return $wpdb;
    }
}
