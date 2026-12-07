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

use context_course;
use context_system;
use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use core_privacy\tests\provider_testcase;
use local_middaghelpdesk\privacy\provider;
use Middag\Demo\Helpdesk\Notification\TicketCreatedNotifier;
use Middag\Demo\Helpdesk\Persistence\Repository\TicketRepository;
use Middag\Demo\Helpdesk\Shell\Moodle\Kernel;
use PHPUnit\Framework\Attributes\CoversNothing;
use stdClass;

/**
 * The plugin's privacy provider on a real Moodle (DEMO-001, "Personal data";
 * DEMO-002, the privacy repository): two users, Alice and Bruno, each with
 * data the other's request must leave intact.
 *
 *  - Alice opened ticket A, wrote two comments (one on each ticket) and
 *    uploaded a file;
 *  - Bruno is the user of the agent assigned to ticket A, opened ticket B and
 *    wrote one comment on ticket A;
 *  - Dora opened ticket C and Eva is its recorded responsible: only the
 *    tickets hold them;
 *  - Carla holds nothing.
 *
 * Runs in Moodle's PHPUnit against the installed plugin (phpunit.xml of this
 * folder), never in the root suite.
 *
 * @internal
 */
#[CoversNothing]
final class PrivacyProviderTest extends provider_testcase
{
    private const string PREFIX = 'local_middaghelpdesk_';

    private stdClass $alice;

    private stdClass $bruno;

    private stdClass $carla;

    private stdClass $dora;

    private stdClass $eva;

    private int $ticketA;

    private int $ticketB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->resetAfterTest();

        global $DB;

        $generator = $this->getDataGenerator();
        $this->alice = $generator->create_user();
        $this->bruno = $generator->create_user();
        $this->carla = $generator->create_user();
        $this->dora = $generator->create_user();
        $this->eva = $generator->create_user();

        $agent = $DB->insert_record(self::PREFIX . 'agents', ['name' => 'Bruno Agent', 'email' => 'bruno@example.com', 'role' => 'agent', 'active' => 1, 'created_at' => 1, 'user_id' => (int) $this->bruno->id]);
        $this->ticketA = (int) $DB->insert_record(self::PREFIX . 'tickets', $this->ticket('Alice cannot print', 'Alice describes the jam.', (int) $this->alice->id, $agent, (int) $this->bruno->id));
        $this->ticketB = (int) $DB->insert_record(self::PREFIX . 'tickets', $this->ticket('Bruno needs a laptop', 'Bruno describes the laptop.', (int) $this->bruno->id, null, 0));
        $DB->insert_record(self::PREFIX . 'comments', $this->comment($this->ticketA, 'Alice', 'Alice first', (int) $this->alice->id, 10));
        $DB->insert_record(self::PREFIX . 'comments', $this->comment($this->ticketA, 'Bruno', 'Bruno answers', (int) $this->bruno->id, 20));
        $DB->insert_record(self::PREFIX . 'comments', $this->comment($this->ticketB, 'Alice', "Alice on Bruno's", (int) $this->alice->id, 30));
        // Dora only opened a ticket; Eva is only its responsible, through an
        // agent whose user link has changed since: tickets alone hold them.
        $DB->insert_record(self::PREFIX . 'tickets', $this->ticket('Dora asks', 'Dora writes.', (int) $this->dora->id, $agent, (int) $this->eva->id));
        $DB->insert_record(self::PREFIX . 'attachments', ['ticket_id' => $this->ticketA, 'user_id' => (int) $this->alice->id, 'token' => str_repeat('a', 32), 'name' => 'jam.txt', 'type' => 'text/plain', 'size' => 3, 'status' => 'attached', 'created_at' => 40]);

        // A message that failed for good: its body quotes Alice's subject.
        $DB->insert_record(self::PREFIX . 'failed', ['body' => 'New ticket #1: Alice cannot print', 'headers' => '{}', 'transport' => 'async', 'timecreated' => 50]);
        // Alice's ticket carries the tags she typed, in the column and the pivot.
        $tag = $DB->insert_record(self::PREFIX . 'tags', ['name' => 'printer']);
        $DB->set_field(self::PREFIX . 'tickets', 'tags', 'printer', ['id' => $this->ticketA]);
        $DB->insert_record(self::PREFIX . 'ticket_tags', ['ticket_id' => $this->ticketA, 'tag_id' => $tag]);

        // The files the plugin keeps in its moodledata folder: Alice's upload
        // and the summary of each ticket, which quotes the subject.
        $this->writeFile('attachments/' . str_repeat('a', 32), 'jam');
        $this->writeFile(sprintf(TicketCreatedNotifier::SUMMARY_PATH, $this->ticketA), 'Alice cannot print');
        $this->writeFile(sprintf(TicketCreatedNotifier::SUMMARY_PATH, $this->ticketB), 'Bruno needs a laptop');
    }

    public function testTheContextsOfAUserAreTheSystemContextOnlyWhenTheHelpDeskHoldsTheirData(): void
    {
        $system = (int) context_system::instance()->id;

        self::assertSame([$system], array_map('intval', provider::get_contexts_for_userid((int) $this->alice->id)->get_contextids()));
        self::assertSame([$system], array_map('intval', provider::get_contexts_for_userid((int) $this->bruno->id)->get_contextids()));
        self::assertSame([$system], array_map('intval', provider::get_contexts_for_userid((int) $this->dora->id)->get_contextids()));
        self::assertSame([$system], array_map('intval', provider::get_contexts_for_userid((int) $this->eva->id)->get_contextids()));
        self::assertSame([], provider::get_contexts_for_userid((int) $this->carla->id)->get_contextids());
    }

    public function testTheUsersOfTheSystemContextAreEveryOpenerResponsibleAuthorUploaderAndAgentUser(): void
    {
        $userlist = new userlist(context_system::instance(), Kernel::COMPONENT);
        provider::get_users_in_context($userlist);

        $ids = array_map('intval', $userlist->get_userids());
        sort($ids);
        self::assertSame([(int) $this->alice->id, (int) $this->bruno->id, (int) $this->dora->id, (int) $this->eva->id], $ids);

        $course = new userlist(context_course::instance((int) $this->getDataGenerator()->create_course()->id), Kernel::COMPONENT);
        provider::get_users_in_context($course);
        self::assertSame([], $course->get_userids());
    }

    public function testTheExportGivesTheOpenerAndAuthorTheirRowsWholeAndTheResponsibleNoSubject(): void
    {
        $this->export($this->alice);
        $writer = writer::with_context(context_system::instance());

        $opened = $writer->get_data([Kernel::COMPONENT, 'tickets_opened'])->tickets;
        self::assertCount(1, $opened);
        self::assertSame('Alice cannot print', $opened[0]['subject']);
        self::assertSame('Alice describes the jam.', $opened[0]['body']);
        self::assertSame(['Alice first', "Alice on Bruno's"], array_column($writer->get_data([Kernel::COMPONENT, 'comments'])->comments, 'body'));
        self::assertSame(['jam.txt'], array_column($writer->get_data([Kernel::COMPONENT, 'attachments'])->attachments, 'name'));
        self::assertEmpty($writer->get_data([Kernel::COMPONENT, 'tickets_responsible']));

        writer::reset();
        $this->export($this->bruno);
        $writer = writer::with_context(context_system::instance());

        $responsible = $writer->get_data([Kernel::COMPONENT, 'tickets_responsible'])->tickets;
        self::assertCount(1, $responsible);
        self::assertSame($this->ticketA, $responsible[0]['id']);
        self::assertTrue($responsible[0]['responsible']);
        self::assertArrayNotHasKey('subject', $responsible[0], "the subject is the opener's data");
        self::assertArrayNotHasKey('body', $responsible[0]);
        self::assertSame(['Bruno needs a laptop'], array_column($writer->get_data([Kernel::COMPONENT, 'tickets_opened'])->tickets, 'subject'));
        self::assertSame(['Bruno answers'], array_column($writer->get_data([Kernel::COMPONENT, 'comments'])->comments, 'body'));
        self::assertSame(['bruno@example.com'], array_column($writer->get_data([Kernel::COMPONENT, 'agent'])->agents, 'email'));
    }

    public function testDeletingOneUserAnonymisesTheirRowsInPlaceAndLeavesTheOtherUserIntact(): void
    {
        provider::delete_data_for_user(new approved_contextlist($this->alice, Kernel::COMPONENT, [(int) context_system::instance()->id]));

        $this->assertAliceIsGone();
        $this->assertBrunoIsIntact();
    }

    public function testDeletingTheResponsibleClearsTheResponsibleAndTheAgentLinkAndKeepsTheAgent(): void
    {
        global $DB;

        provider::delete_data_for_user(new approved_contextlist($this->bruno, Kernel::COMPONENT, [(int) context_system::instance()->id]));

        $ticketA = $DB->get_record(self::PREFIX . 'tickets', ['id' => $this->ticketA], '*', MUST_EXIST);
        self::assertSame(0, (int) $ticketA->assignee_user_id);
        self::assertNotNull($ticketA->agent_id, 'the assigned agent stays');
        self::assertSame(0, $DB->count_records(self::PREFIX . 'agents', ['user_id' => (int) $this->bruno->id]));
        self::assertSame(1, $DB->count_records(self::PREFIX . 'agents'), 'the agent stays');
        $agent = $DB->get_record(self::PREFIX . 'agents', [], '*', MUST_EXIST);
        self::assertSame(['[deleted]', ''], [$agent->name, $agent->email], "the agent's identity goes with the link");
        self::assertSame([TicketRepository::DELETED_SUBJECT, 0], [$DB->get_field(self::PREFIX . 'tickets', 'subject', ['id' => $this->ticketB]), (int) $DB->get_field(self::PREFIX . 'tickets', 'user_id', ['id' => $this->ticketB])]);
        self::assertFalse($this->pluginFileExists(sprintf(TicketCreatedNotifier::SUMMARY_PATH, $this->ticketB)));

        // Alice keeps her ticket, its subject and her comments.
        self::assertSame(['Alice cannot print', (int) $this->alice->id], [$ticketA->subject, (int) $ticketA->user_id]);
        self::assertSame(2, $DB->count_records(self::PREFIX . 'comments', ['user_id' => (int) $this->alice->id]));
        self::assertTrue($this->pluginFileExists('attachments/' . str_repeat('a', 32)));
        self::assertTrue($this->pluginFileExists(sprintf(TicketCreatedNotifier::SUMMARY_PATH, $this->ticketA)));
    }

    public function testTheMetadataDeclaresEveryStoredPersonalFieldAndTheMailbox(): void
    {
        $fields = [];
        foreach (provider::get_metadata(new collection(Kernel::COMPONENT))->get_collection() as $item) {
            $fields[$item->get_name()] = array_keys($item->get_privacy_fields());
        }

        foreach ([
            'tickets' => ['user_id', 'assignee_user_id', 'customer_id', 'subject', 'body', 'tags', 'created_at'],
            'comments' => ['user_id', 'author', 'body', 'created_at', 'deleted_at'],
            'attachments' => ['user_id', 'ticket_id', 'name', 'type', 'size', 'created_at'],
            'agents' => ['user_id', 'name', 'email'],
            'failed' => ['body', 'headers', 'timecreated'],
            'customers' => ['name', 'email', 'phone', 'company'],
        ] as $table => $expected) {
            self::assertEqualsCanonicalizing($expected, $fields[self::PREFIX . $table] ?? [], $table);
        }

        self::assertEqualsCanonicalizing(['subject', 'priority'], $fields['helpdesk_mail'] ?? []);
    }

    public function testDeletingAUserlistDeletesOnlyTheListedUsers(): void
    {
        provider::delete_data_for_users(new approved_userlist(context_system::instance(), Kernel::COMPONENT, [(int) $this->alice->id]));

        $this->assertAliceIsGone();
        $this->assertBrunoIsIntact();
    }

    public function testDeletingTheSystemContextLeavesNoUserIdAndKeepsTheConversation(): void
    {
        global $DB;

        provider::delete_data_for_all_users_in_context(context_system::instance());

        self::assertSame(0, $DB->count_records_select(self::PREFIX . 'tickets', 'user_id <> 0 OR assignee_user_id <> 0'));
        self::assertSame(0, $DB->count_records_select(self::PREFIX . 'comments', 'user_id <> 0 OR deleted_at IS NULL'));
        self::assertSame(0, $DB->count_records_select(self::PREFIX . 'agents', 'user_id <> 0'));
        self::assertSame(0, $DB->count_records(self::PREFIX . 'attachments'));
        self::assertFalse($this->pluginFileExists(sprintf(TicketCreatedNotifier::SUMMARY_PATH, $this->ticketA)));
        self::assertFalse($this->pluginFileExists(sprintf(TicketCreatedNotifier::SUMMARY_PATH, $this->ticketB)));
        self::assertSame(3, $DB->count_records(self::PREFIX . 'tickets'), 'the tickets stay');
        self::assertSame(3, $DB->count_records(self::PREFIX . 'comments'), 'the comments stay in place');
    }

    public function testARequestOutsideTheSystemContextChangesNothing(): void
    {
        global $DB;

        $before = [$DB->get_records(self::PREFIX . 'tickets'), $DB->get_records(self::PREFIX . 'comments'), $DB->get_records(self::PREFIX . 'attachments')];
        $course = context_course::instance((int) $this->getDataGenerator()->create_course()->id);

        provider::delete_data_for_all_users_in_context($course);
        provider::delete_data_for_user(new approved_contextlist($this->alice, Kernel::COMPONENT, [(int) $course->id]));
        provider::delete_data_for_users(new approved_userlist($course, Kernel::COMPONENT, [(int) $this->alice->id]));

        self::assertEquals($before, [$DB->get_records(self::PREFIX . 'tickets'), $DB->get_records(self::PREFIX . 'comments'), $DB->get_records(self::PREFIX . 'attachments')]);
    }

    private function assertAliceIsGone(): void
    {
        global $DB;

        $ticket = $DB->get_record(self::PREFIX . 'tickets', ['id' => $this->ticketA], '*', MUST_EXIST);
        self::assertSame(TicketRepository::DELETED_SUBJECT, $ticket->subject);
        self::assertNull($ticket->body);
        self::assertSame(0, (int) $ticket->user_id);

        $comments = array_values($DB->get_records(self::PREFIX . 'comments', ['ticket_id' => $this->ticketA], 'created_at ASC'));
        self::assertCount(2, $comments, 'the comment stays in the conversation');
        self::assertSame([0, ''], [(int) $comments[0]->user_id, $comments[0]->author]);
        self::assertNull($comments[0]->body);
        self::assertNotNull($comments[0]->deleted_at);
        self::assertSame(0, $DB->count_records(self::PREFIX . 'comments', ['user_id' => (int) $this->alice->id]));
        self::assertSame(0, $DB->count_records(self::PREFIX . 'attachments', ['user_id' => (int) $this->alice->id]));
        self::assertFalse($this->pluginFileExists('attachments/' . str_repeat('a', 32)), 'the upload file goes with its row');
        self::assertNull($ticket->tags, 'the tags Alice typed go');
        self::assertSame(0, $DB->count_records(self::PREFIX . 'ticket_tags', ['ticket_id' => $this->ticketA]));
        self::assertSame(0, $DB->count_records(self::PREFIX . 'failed'), 'a failed message may quote her subject');
        self::assertFalse($this->pluginFileExists(sprintf(TicketCreatedNotifier::SUMMARY_PATH, $this->ticketA)), 'the summary quotes the subject');
        self::assertSame([], provider::get_contexts_for_userid((int) $this->alice->id)->get_contextids());
    }

    private function assertBrunoIsIntact(): void
    {
        global $DB;

        $ticketA = $DB->get_record(self::PREFIX . 'tickets', ['id' => $this->ticketA], '*', MUST_EXIST);
        self::assertSame((int) $this->bruno->id, (int) $ticketA->assignee_user_id, 'Bruno stays the responsible of ticket A');

        $ticketB = $DB->get_record(self::PREFIX . 'tickets', ['id' => $this->ticketB], '*', MUST_EXIST);
        self::assertSame(['Bruno needs a laptop', 'Bruno describes the laptop.', (int) $this->bruno->id], [$ticketB->subject, $ticketB->body, (int) $ticketB->user_id]);

        $answer = $DB->get_record(self::PREFIX . 'comments', ['user_id' => (int) $this->bruno->id], '*', MUST_EXIST);
        self::assertSame(['Bruno', 'Bruno answers'], [$answer->author, $answer->body]);
        self::assertNull($answer->deleted_at);
        self::assertSame(1, $DB->count_records(self::PREFIX . 'agents', ['user_id' => (int) $this->bruno->id]));
        self::assertTrue($this->pluginFileExists(sprintf(TicketCreatedNotifier::SUMMARY_PATH, $this->ticketB)));
    }

    private function writeFile(string $path, string $contents): void
    {
        global $CFG;

        $full = $CFG->dataroot . '/' . Kernel::COMPONENT . '/' . $path;
        make_writable_directory(\dirname($full));
        file_put_contents($full, $contents);
    }

    private function pluginFileExists(string $path): bool
    {
        global $CFG;

        return is_file($CFG->dataroot . '/' . Kernel::COMPONENT . '/' . $path);
    }

    private function export(stdClass $user): void
    {
        provider::export_user_data(new approved_contextlist($user, Kernel::COMPONENT, [(int) context_system::instance()->id]));
    }

    /**
     * @return array<string, mixed>
     */
    private function ticket(string $subject, string $body, int $userId, ?int $agentId, int $assigneeUserId): array
    {
        return ['subject' => $subject, 'body' => $body, 'status' => 'open', 'priority' => 'normal', 'channel' => 'web', 'customer_id' => 1, 'agent_id' => $agentId, 'created_at' => 1, 'user_id' => $userId, 'assignee_user_id' => $assigneeUserId];
    }

    /**
     * @return array<string, mixed>
     */
    private function comment(int $ticketId, string $author, string $body, int $userId, int $createdAt): array
    {
        return ['ticket_id' => $ticketId, 'author' => $author, 'body' => $body, 'is_internal' => 0, 'created_at' => $createdAt, 'user_id' => $userId];
    }
}
