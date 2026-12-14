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

use Middag\Demo\Helpdesk\Command\EscalateSlaCommand;
use Middag\Demo\Helpdesk\Notification\TicketCreatedNotifier;
use Middag\Demo\Helpdesk\Shell\WordPress\Kernel;
use Middag\Demo\Helpdesk\Shell\WordPress\Privacy\HelpdeskPersonalData;
use Middag\Framework\Exception\MiddagInfrastructureException;
use Middag\WordPress\Database\WpTableNames;
use Middag\WordPress\Exception\WordPressDatabaseException;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WP_Error;
use wpdb;

/**
 * The help desk in WordPress's personal data tools: the exporter and the
 * eraser the plugin registers through the adapter's PrivacyRegistrar, called
 * as WordPress calls them, through the privacy filters. The reach is the
 * Moodle shell's: the tickets the user opened and those the user was
 * responsible of, the comments, the uploads, the linked agent and the failed
 * messages a user-context stamp ties to the user. Erasure anonymises in
 * place, deletes the upload (file and row), the summary of an opened ticket
 * and the user's failed messages, and another user's rows stay. A store that fails leaves
 * no summary behind, and a retry finds the uploads again. A failure table
 * that wpdb cannot read or delete from throws instead of reporting no failed
 * messages, and the erasure rolls back. A user without
 * helpdesk:supervise gets a WP_Error and nothing changes.
 *
 * @internal
 */
#[CoversNothing]
final class PersonalDataTest extends TestCase
{
    private int $user = 0;

    private string $email = '';

    /** @var array<string, list<int>> */
    private array $rows = ['tickets' => [], 'comments' => [], 'agents' => [], 'attachments' => [], 'messenger_failures' => []];

    private string $token = '';

    private string $summary = '';

    private int $previousUser = 0;

    protected function setUp(): void
    {
        $this->previousUser = get_current_user_id();
        $this->email = 'privacy-' . bin2hex(random_bytes(4)) . '@example.com';
        $user = wp_insert_user(['user_login' => 'privacy-' . bin2hex(random_bytes(4)), 'user_email' => $this->email, 'user_pass' => wp_generate_password(24)]);
        self::assertIsInt($user);
        $this->user = $user;

        $opened = $this->insert('tickets', ['subject' => 'Opened by the requester', 'body' => 'Private description', 'customer_id' => 1, 'user_id' => $this->user, 'created_at' => time()]);
        $this->insert('tickets', ['subject' => 'Assigned to the requester', 'body' => "Another user's description", 'customer_id' => 1, 'user_id' => 1, 'assignee_user_id' => $this->user, 'created_at' => time()]);
        $this->insert('tickets', ['subject' => "Not the requester's", 'body' => 'Stays', 'customer_id' => 1, 'user_id' => 1, 'created_at' => time()]);
        $this->insert('comments', ['ticket_id' => $opened, 'author' => 'Requester', 'body' => 'Private comment', 'user_id' => $this->user, 'created_at' => time()]);
        $this->insert('agents', ['name' => 'Requester Agent', 'email' => $this->email, 'user_id' => $this->user, 'created_at' => time()]);

        // Three failed messages in the adapter's failure table: one whose
        // stamps name another user and then the requester (the requester's),
        // one stamped with another user only, and one sent as system work.
        $this->failed([1, $this->user]);
        $this->failed([1]);
        $this->failed(null);

        // The requester's upload and the summary file of the opened ticket, in the plugin's store.
        $this->token = bin2hex(random_bytes(16));
        $this->insert('attachments', ['ticket_id' => $opened, 'user_id' => $this->user, 'token' => $this->token, 'name' => 'notes.txt', 'type' => 'text/plain', 'size' => 5, 'status' => 'attached', 'created_at' => time()]);
        Kernel::privateStore()->write($this->upload(), 'notes');
        $this->summary = \sprintf(TicketCreatedNotifier::SUMMARY_PATH, $opened);
        Kernel::privateStore()->write($this->summary, 'Subject: Opened by the requester');
    }

    protected function tearDown(): void
    {
        $wpdb = $this->wpdb();
        Kernel::privateStore()->delete($this->upload());
        Kernel::privateStore()->delete($this->summary);

        foreach ($this->rows as $table => $ids) {
            foreach ($ids as $id) {
                $wpdb->delete($this->table($table), ['id' => $id]);
            }
        }

        require_once ABSPATH . 'wp-admin/includes/user.php';
        wp_delete_user($this->user);
        wp_set_current_user($this->previousUser);
    }

    #[Test]
    public function theExporterGivesTheRequestersTicketsCommentsAndAgent(): void
    {
        wp_set_current_user(1);
        $result = $this->entryOf('wp_privacy_personal_data_exporters')($this->email, 1);

        self::assertIsArray($result);
        self::assertTrue($result['done']);
        $groups = array_count_values(array_column($result['data'], 'group_id'));
        self::assertSame(1, $groups['middag-helpdesk-tickets-opened'] ?? 0);
        self::assertSame(1, $groups['middag-helpdesk-tickets-responsible'] ?? 0);
        self::assertSame(1, $groups['middag-helpdesk-comments'] ?? 0);
        self::assertSame(1, $groups['middag-helpdesk-agent'] ?? 0);
        self::assertSame(1, $groups['middag-helpdesk-failed-messages'] ?? 0, 'only the failed message a stamp ties to the requester');
        $values = json_encode($result['data'], JSON_THROW_ON_ERROR);
        self::assertStringContainsString('Private description', $values);
        self::assertStringNotContainsString("Another user's description", $values, 'a ticket the requester was responsible of is exported without its description');
        self::assertStringNotContainsString('Not the requester', $values);
    }

    #[Test]
    public function theEraserAnonymisesInPlaceAndLeavesAnotherUsersRows(): void
    {
        wp_set_current_user(1);
        $result = $this->entryOf('wp_privacy_personal_data_erasers')($this->email, 1);

        self::assertIsArray($result);
        self::assertTrue($result['done']);
        self::assertTrue($result['items_removed']);
        self::assertTrue($result['items_retained'], 'the tickets and comments stay, anonymised');

        [$opened, $assigned, $other] = $this->rows['tickets'];
        self::assertSame(['0', null], $this->row('tickets', $opened, 'user_id', 'body'));
        self::assertSame(['1', '0'], $this->row('tickets', $assigned, 'user_id', 'assignee_user_id'));
        self::assertSame(["Not the requester's", 'Stays'], $this->row('tickets', $other, 'subject', 'body'));
        self::assertSame(['0', ''], $this->row('comments', $this->rows['comments'][0], 'user_id', 'author'));
        self::assertNotNull($this->row('comments', $this->rows['comments'][0], 'deleted_at')[0]);
        self::assertSame(['0', ''], $this->row('agents', $this->rows['agents'][0], 'user_id', 'email'));
        self::assertFalse(Kernel::privateStore()->exists($this->upload()), 'the upload file goes');
        self::assertNull($this->rowOrNull('attachments', $this->rows['attachments'][0]), 'the upload row goes');
        self::assertFalse(Kernel::privateStore()->exists($this->summary), 'the summary of the opened ticket goes');

        [$requesters, $anothers, $system] = $this->rows['messenger_failures'];
        self::assertNull($this->rowOrNull('messenger_failures', $requesters), "the requester's failed message goes");
        self::assertNotNull($this->rowOrNull('messenger_failures', $anothers), "another user's failed message stays");
        self::assertNotNull($this->rowOrNull('messenger_failures', $system), 'a failed message with no user stays');
    }

    #[Test]
    public function aStoreThatFailsLeavesNoSummaryAndARetryFinishesTheUploads(): void
    {
        wp_set_current_user(1);
        // The upload's directory without write permission: the store cannot unlink the file and throws.
        $file = $this->storedFile($this->upload());
        self::assertNotNull($file);
        $directory = \dirname($file);
        $mode = fileperms($directory) & 0o777;
        chmod($directory, 0o555);

        try {
            $this->entryOf('wp_privacy_personal_data_erasers')($this->email, 1);
            self::fail('the store failure reaches WordPress');
        } catch (MiddagInfrastructureException) {
            // The request fails; WordPress shows it and the operator retries.
        } finally {
            chmod($directory, $mode);
        }

        self::assertFalse(Kernel::privateStore()->exists($this->summary), 'the summary went before the transaction');
        self::assertSame(['0', null], $this->row('tickets', $this->rows['tickets'][0], 'user_id', 'body'), 'the tickets were anonymised');
        self::assertNotNull($this->rowOrNull('attachments', $this->rows['attachments'][0]), 'the upload row waits for the retry');

        $result = $this->entryOf('wp_privacy_personal_data_erasers')($this->email, 1);

        self::assertIsArray($result);
        self::assertTrue($result['done']);
        self::assertNull($this->rowOrNull('attachments', $this->rows['attachments'][0]), 'the retry finds the upload by its user id');
        self::assertFalse(Kernel::privateStore()->exists($this->upload()), 'and deletes its file');
    }

    #[Test]
    public function aFailedDeleteOfAFailedMessageRollsTheErasureBack(): void
    {
        wp_set_current_user(1);
        // wpdb answers a failed query with false and no exception: the DELETE
        // on the failure table is sent to a table that does not exist.
        $table = $this->table('messenger_failures');
        $broken = static fn (string $query): string => str_starts_with($query, "DELETE FROM `{$table}`")
            ? str_replace("`{$table}`", "`{$table}_missing`", $query)
            : $query;
        $wpdb = $this->wpdb();
        $suppressed = $wpdb->suppress_errors(true);
        add_filter('query', $broken);

        try {
            $this->entryOf('wp_privacy_personal_data_erasers')($this->email, 1);
            self::fail('the failed delete reaches WordPress');
        } catch (WordPressDatabaseException) {
            // The request fails; the operator retries.
        } finally {
            remove_filter('query', $broken);
            $wpdb->suppress_errors($suppressed);
        }

        self::assertNotNull($this->rowOrNull('messenger_failures', $this->rows['messenger_failures'][0]), "the requester's failed message stays");
        self::assertSame([(string) $this->user, 'Private description'], $this->row('tickets', $this->rows['tickets'][0], 'user_id', 'body'), 'the transaction rolled back');
        self::assertSame([(string) $this->user], $this->row('agents', $this->rows['agents'][0], 'user_id'), 'the agent keeps its user');
        self::assertNotNull($this->rowOrNull('attachments', $this->rows['attachments'][0]), 'the upload waits for the retry');

        $result = $this->entryOf('wp_privacy_personal_data_erasers')($this->email, 1);

        self::assertIsArray($result);
        self::assertTrue($result['items_removed']);
        self::assertNull($this->rowOrNull('messenger_failures', $this->rows['messenger_failures'][0]), 'the retry deletes the failed message');
        self::assertSame(['0', null], $this->row('tickets', $this->rows['tickets'][0], 'user_id', 'body'));
    }

    #[Test]
    public function anUnreadableFailureTableFailsTheExportInsteadOfReportingNone(): void
    {
        wp_set_current_user(1);
        $table = $this->table('messenger_failures');
        $broken = static fn (string $query): string => str_contains($query, "FROM {$table} ")
            ? str_replace("FROM {$table} ", "FROM {$table}_missing ", $query)
            : $query;
        $wpdb = $this->wpdb();
        $suppressed = $wpdb->suppress_errors(true);
        add_filter('query', $broken);

        try {
            $this->entryOf('wp_privacy_personal_data_exporters')($this->email, 1);
            self::fail('the failed read reaches WordPress');
        } catch (WordPressDatabaseException) {
            // The request fails instead of exporting no failed messages.
        } finally {
            remove_filter('query', $broken);
            $wpdb->suppress_errors($suppressed);
        }

        self::assertNotNull($this->rowOrNull('messenger_failures', $this->rows['messenger_failures'][0]));
    }

    #[Test]
    public function aUserWithoutSuperviseGetsAnErrorAndNothingChanges(): void
    {
        wp_set_current_user($this->user);

        self::assertInstanceOf(WP_Error::class, $this->entryOf('wp_privacy_personal_data_exporters')($this->email, 1));
        self::assertInstanceOf(WP_Error::class, $this->entryOf('wp_privacy_personal_data_erasers')($this->email, 1));
        self::assertSame([(string) $this->user, 'Private description'], $this->row('tickets', $this->rows['tickets'][0], 'user_id', 'body'));
        self::assertNotNull($this->rowOrNull('messenger_failures', $this->rows['messenger_failures'][0]), "the requester's failed message stays");
    }

    private function entryOf(string $filter): callable
    {
        /** @var array<string, array{callback: callable}> $entries */
        $entries = apply_filters($filter, []);
        self::assertArrayHasKey(HelpdeskPersonalData::KEY, $entries, 'the plugin registered its entry');

        return $entries[HelpdeskPersonalData::KEY]['callback'];
    }

    /**
     * A row of the plugin's failure table as the adapter's failure transport
     * writes it: the command's payload as the body and the serializer's
     * headers as JSON, with the `user-context` stamps when the list is given.
     *
     * @param null|list<int> $userIds
     */
    private function failed(?array $userIds): void
    {
        $headers = ['type' => EscalateSlaCommand::class];

        if ($userIds !== null) {
            $headers['X-Message-Stamp-user-context'] = json_encode(array_map(static fn (int $id): array => ['userId' => $id], $userIds), JSON_THROW_ON_ERROR);
        }

        $this->insert('messenger_failures', [
            'body' => json_encode(['ticketId' => $this->rows['tickets'][0], 'priority' => 'urgent', 'reason' => 'sla'], JSON_THROW_ON_ERROR),
            'headers' => json_encode($headers, JSON_THROW_ON_ERROR),
            'transport' => 'async',
            'created_gmt' => gmdate('Y-m-d H:i:s'),
        ]);
    }

    /**
     * @param array<string, mixed> $values
     */
    private function insert(string $table, array $values): int
    {
        $wpdb = $this->wpdb();
        self::assertNotFalse($wpdb->insert($this->table($table), $values), $wpdb->last_error);
        $this->rows[$table][] = (int) $wpdb->insert_id;

        return (int) $wpdb->insert_id;
    }

    /**
     * @return list<null|string>
     */
    private function row(string $table, int $id, string ...$columns): array
    {
        $wpdb = $this->wpdb();
        $row = $wpdb->get_row($wpdb->prepare('SELECT ' . implode(', ', $columns) . " FROM {$this->table($table)} WHERE id = %d", $id), ARRAY_A);
        self::assertIsArray($row);

        return array_values($row);
    }

    private function upload(): string
    {
        return 'attachments/' . $this->token . '.bin';
    }

    /** The real path of a file of the plugin's store, null when there is none. */
    private function storedFile(string $path): ?string
    {
        $uploads = wp_upload_dir(null, false);
        $found = glob($uploads['basedir'] . '/middaglib-private/*/' . $path) ?: [];

        return $found === [] ? null : $found[0];
    }

    /**
     * @return null|array<string, mixed>
     */
    private function rowOrNull(string $table, int $id): ?array
    {
        $wpdb = $this->wpdb();
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$this->table($table)} WHERE id = %d", $id), ARRAY_A);

        return \is_array($row) ? $row : null;
    }

    private function table(string $logical): string
    {
        return (new WpTableNames($this->wpdb(), Kernel::TABLE_PREFIX))->physical($logical);
    }

    private function wpdb(): wpdb
    {
        global $wpdb;
        self::assertInstanceOf(wpdb::class, $wpdb);

        return $wpdb;
    }
}
