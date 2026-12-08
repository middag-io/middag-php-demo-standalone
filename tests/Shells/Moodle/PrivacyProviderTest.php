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
use Middag\Demo\Helpdesk\Command\EscalateSlaCommand;
use Middag\Demo\Helpdesk\Notification\TicketCreatedNotifier;
use Middag\Demo\Helpdesk\Persistence\Repository\TicketRepository;
use Middag\Demo\Helpdesk\Shell\Moodle\Kernel;
use PHPUnit\Framework\Attributes\CoversNothing;
use stdClass;
use Throwable;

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

        // Messages that failed for good, as the framework's serializer writes
        // them: one ran as Alice, one as Bruno, one as no user.
        $DB->insert_record(self::PREFIX . 'failed', $this->failed($this->ticketA, (int) $this->alice->id, 50));
        $DB->insert_record(self::PREFIX . 'failed', $this->failed($this->ticketB, (int) $this->bruno->id, 51));
        $DB->insert_record(self::PREFIX . 'failed', $this->failed($this->ticketB, null, 52));
        // Alice's ticket carries the tags she typed, in the column and the
        // pivot: `printer` only on her ticket, `shared` on Bruno's too.
        $printer = $DB->insert_record(self::PREFIX . 'tags', ['name' => 'printer']);
        $shared = $DB->insert_record(self::PREFIX . 'tags', ['name' => 'shared']);
        $DB->set_field(self::PREFIX . 'tickets', 'tags', 'printer,shared', ['id' => $this->ticketA]);
        $DB->set_field(self::PREFIX . 'tickets', 'tags', 'shared', ['id' => $this->ticketB]);
        $DB->insert_record(self::PREFIX . 'ticket_tags', ['ticket_id' => $this->ticketA, 'tag_id' => $printer]);
        $DB->insert_record(self::PREFIX . 'ticket_tags', ['ticket_id' => $this->ticketA, 'tag_id' => $shared]);
        $DB->insert_record(self::PREFIX . 'ticket_tags', ['ticket_id' => $this->ticketB, 'tag_id' => $shared]);

        // The files the plugin keeps in its moodledata folder: Alice's upload
        // and the summary of each ticket, which quotes the subject.
        $this->writeFile('attachments/' . str_repeat('a', 32) . '.bin', 'jam');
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
        self::assertSame([50], array_column($writer->get_data([Kernel::COMPONENT, 'failed_messages'])->messages, 'timecreated'), 'only the message that ran as her');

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

    public function testAFailedMessageAloneMakesItsUserKnownExportedAndDeleted(): void
    {
        global $DB;

        $system = (int) context_system::instance()->id;
        $DB->insert_record(self::PREFIX . 'failed', $this->failed($this->ticketB, (int) $this->carla->id, 53));

        self::assertSame([$system], array_map('intval', provider::get_contexts_for_userid((int) $this->carla->id)->get_contextids()));
        $userlist = new userlist(context_system::instance(), Kernel::COMPONENT);
        provider::get_users_in_context($userlist);
        self::assertContains((int) $this->carla->id, array_map('intval', $userlist->get_userids()));

        $this->export($this->carla);
        self::assertSame([53], array_column(writer::with_context(context_system::instance())->get_data([Kernel::COMPONENT, 'failed_messages'])->messages, 'timecreated'));

        provider::delete_data_for_user(new approved_contextlist($this->carla, Kernel::COMPONENT, [$system]));
        self::assertSame([50, 51, 52], $this->failedTimes());
        self::assertSame([], provider::get_contexts_for_userid((int) $this->carla->id)->get_contextids());
    }

    public function testAFailedMessageBelongsToEveryUserItsStampsNameAndOnlyToADecimalId(): void
    {
        global $DB;

        // Two stamps: the runtime runs the message as the last one, Carla, and
        // the earlier one names Alice: the row is the data of both.
        $DB->insert_record(self::PREFIX . 'failed', $this->failed($this->ticketB, (int) $this->carla->id, 60, (int) $this->alice->id));
        // A zero-padded id is not an id the adapter accepts: no owner.
        $DB->insert_record(self::PREFIX . 'failed', $this->failed($this->ticketB, '0' . $this->dora->id, 61));
        // A decimal string is.
        $DB->insert_record(self::PREFIX . 'failed', $this->failed($this->ticketB, (string) $this->eva->id, 62));
        // A decimal string beyond the integer range is not an id the adapter accepts.
        $DB->insert_record(self::PREFIX . 'failed', $this->failed($this->ticketB, '99999999999999999999', 63));
        // A JSON integer beyond the integer range decodes to a float, which is not an id either.
        $DB->insert_record(self::PREFIX . 'failed', $this->failedWithRawStamps($this->ticketB, '[{"userId":99999999999999999999}]', 64));

        $this->export($this->carla);
        self::assertSame([60], array_column(writer::with_context(context_system::instance())->get_data([Kernel::COMPONENT, 'failed_messages'])->messages, 'timecreated'));
        writer::reset();
        $this->export($this->alice);
        self::assertSame([50, 60], array_column(writer::with_context(context_system::instance())->get_data([Kernel::COMPONENT, 'failed_messages'])->messages, 'timecreated'), 'an earlier stamp names Alice too');
        writer::reset();
        $this->export($this->dora);
        self::assertEmpty(writer::with_context(context_system::instance())->get_data([Kernel::COMPONENT, 'failed_messages']));
        writer::reset();
        $this->export($this->eva);
        self::assertSame([62], array_column(writer::with_context(context_system::instance())->get_data([Kernel::COMPONENT, 'failed_messages'])->messages, 'timecreated'));

        provider::delete_data_for_user(new approved_contextlist($this->alice, Kernel::COMPONENT, [(int) context_system::instance()->id]));
        self::assertSame([51, 52, 61, 62, 63, 64], $this->failedTimes(), "Alice's delete removes the row her earlier stamp names, and no row that only overflows");
    }

    public function testDeletingOneUserAnonymisesTheirRowsInPlaceAndLeavesTheOtherUserIntact(): void
    {
        provider::delete_data_for_user(new approved_contextlist($this->alice, Kernel::COMPONENT, [(int) context_system::instance()->id]));

        $this->assertAliceIsGone();
        $this->assertBrunoIsIntact();
    }

    public function testAStoreThatFailsLeavesNoSummaryAndARetryFinishesTheUploads(): void
    {
        global $CFG, $DB;

        // The upload's folder without write permission: the store cannot
        // unlink the file and throws after the transaction has committed.
        $directory = $CFG->dataroot . '/' . Kernel::COMPONENT . '/attachments';
        $mode = fileperms($directory) & 0o777;
        chmod($directory, 0o555);
        $contexts = new approved_contextlist($this->alice, Kernel::COMPONENT, [(int) context_system::instance()->id]);

        try {
            provider::delete_data_for_user($contexts);
            self::fail('the store failure reaches the privacy API');
        } catch (Throwable) {
            // The request fails; Moodle's privacy tool retries it.
        } finally {
            chmod($directory, $mode);
        }

        self::assertFalse($this->pluginFileExists(sprintf(TicketCreatedNotifier::SUMMARY_PATH, $this->ticketA)), 'the summary went before the transaction');
        self::assertSame(0, (int) $DB->get_field(self::PREFIX . 'tickets', 'user_id', ['id' => $this->ticketA]), 'the tickets were anonymised');
        self::assertSame(1, $DB->count_records(self::PREFIX . 'attachments', ['user_id' => (int) $this->alice->id]), 'the upload row waits for the retry');

        provider::delete_data_for_user($contexts);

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
        self::assertTrue($this->pluginFileExists('attachments/' . str_repeat('a', 32) . '.bin'));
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
            'failed' => ['body', 'headers', 'transport', 'timecreated'],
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
        self::assertSame([52], $this->failedTimes(), 'only the message that ran as no user stays');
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
        self::assertFalse($this->pluginFileExists('attachments/' . str_repeat('a', 32) . '.bin'), 'the upload file goes with its row');
        self::assertNull($ticket->tags, 'the tags Alice typed go');
        self::assertSame(0, $DB->count_records(self::PREFIX . 'ticket_tags', ['ticket_id' => $this->ticketA]));
        self::assertSame([51, 52], $this->failedTimes(), 'her failed message goes, the others stay');
        self::assertFalse($DB->record_exists(self::PREFIX . 'tags', ['name' => 'printer']), 'a tag no other ticket carries goes');
        self::assertTrue($DB->record_exists(self::PREFIX . 'tags', ['name' => 'shared']), "a tag Bruno's ticket carries stays");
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
        self::assertSame(1, $DB->count_records(self::PREFIX . 'ticket_tags', ['ticket_id' => $this->ticketB]));
    }

    /**
     * A failure row as the framework's CommandSerializer writes it: the
     * escalation's payload, and the user it ran as in the last `user-context`
     * stamp, after the earlier stamps given.
     *
     * @return array<string, int|string>
     */
    private function failed(int $ticketId, int|string|null $userId, int $time, int|string|null ...$earlier): array
    {
        $headers = ['type' => EscalateSlaCommand::class];
        if ($userId !== null) {
            $stamps = array_map(static fn (int|string|null $id): array => ['userId' => $id], [...$earlier, $userId]);
            $headers['X-Message-Stamp-user-context'] = json_encode($stamps, JSON_THROW_ON_ERROR);
        }

        return [
            'body' => json_encode(['ticketId' => $ticketId, 'priority' => 'high', 'reason' => 'created'], JSON_THROW_ON_ERROR),
            'headers' => json_encode($headers, JSON_THROW_ON_ERROR),
            'transport' => 'async',
            'timecreated' => $time,
        ];
    }

    /**
     * A failed row whose user-context header is the given JSON, written as is,
     * so a literal json_encode() cannot write (an integer beyond the integer
     * range) reaches the adapter.
     *
     * @return array<string, int|string>
     */
    private function failedWithRawStamps(int $ticketId, string $stampsJson, int $time): array
    {
        $row = $this->failed($ticketId, null, $time);
        $headers = json_decode((string) $row['headers'], true, 512, JSON_THROW_ON_ERROR);
        \assert(\is_array($headers));
        $headers['X-Message-Stamp-user-context'] = $stampsJson;
        $row['headers'] = json_encode($headers, JSON_THROW_ON_ERROR);

        return $row;
    }

    /**
     * @return list<int>
     */
    private function failedTimes(): array
    {
        global $DB;

        $times = array_map('intval', array_values($DB->get_fieldset_sql('SELECT timecreated FROM {' . self::PREFIX . 'failed}')));
        sort($times);

        return $times;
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
