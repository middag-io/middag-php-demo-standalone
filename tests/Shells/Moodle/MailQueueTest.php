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

namespace Middag\Demo\Helpdesk\Tests\Shells\Moodle;

use advanced_testcase;
use local_middaghelpdesk\task\messenger_adhoc_task;
use Middag\Demo\Helpdesk\Command\MailNewTicketCommand;
use Middag\Demo\Helpdesk\Event\TicketCreated;
use Middag\Demo\Helpdesk\Shell\Moodle\Kernel;
use Middag\Framework\Kernel\Container\EventDispatcherRegistrar;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * The new-ticket mail on Moodle, as MailFailureTest proves it on the
 * standalone target: the TicketCreated event the ticket creation fires leaves
 * MailNewTicketCommand as a row of the plugin's messenger adhoc task and
 * sends no mail, so a site without a working mail transport cannot fail the
 * ticket creation. The task runs later, on cron.
 *
 * Runs in Moodle's PHPUnit against the installed plugin, never in the root suite.
 *
 * @internal
 */
#[CoversNothing]
final class MailQueueTest extends advanced_testcase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->resetAfterTest();
        Kernel::resetAll();
    }

    protected function tearDown(): void
    {
        Kernel::resetAll();
        parent::tearDown();
    }

    public function testATicketCreatedEventQueuesTheMailAndSendsNothing(): void
    {
        $sink = $this->redirectEmails();
        Kernel::init();

        EventDispatcherRegistrar::resolve(Kernel::container())->dispatch(new TicketCreated(4242, 'normal'));
        // The bus logs the send at info level, which the adapter's logger
        // writes through debugging() on a developer site such as PHPUnit's.
        $this->resetDebugging();

        self::assertSame([['ticketId' => 4242]], $this->queuedMails(), 'one MailNewTicketCommand waits as an adhoc task');
        self::assertSame(0, $sink->count(), 'the request sends no mail');
        $sink->close();
    }

    /**
     * The payloads of the MailNewTicketCommand rows of the plugin's adhoc task.
     *
     * @return list<mixed>
     */
    private function queuedMails(): array
    {
        global $DB;

        $payloads = [];

        foreach ($DB->get_records('task_adhoc', ['classname' => '\\' . messenger_adhoc_task::class], 'id') as $row) {
            $data = json_decode((string) $row->customdata, true);

            if (\is_array($data) && ($data['headers']['type'] ?? null) === MailNewTicketCommand::class) {
                $payloads[] = json_decode((string) ($data['body'] ?? ''), true);
            }
        }

        return $payloads;
    }
}
