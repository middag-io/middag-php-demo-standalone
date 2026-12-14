<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 MIDDAG

declare(strict_types=1);

namespace Middag\Demo\Helpdesk\Shell\Moodle\Privacy;

use context_system;
use core\context;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use Middag\Demo\Helpdesk\Entity\Agent;
use Middag\Demo\Helpdesk\Entity\Attachment;
use Middag\Demo\Helpdesk\Entity\Comment;
use Middag\Demo\Helpdesk\Entity\Ticket;
use Middag\Demo\Helpdesk\Notification\TicketCreatedNotifier;
use Middag\Demo\Helpdesk\Persistence\Repository\AgentRepository;
use Middag\Demo\Helpdesk\Persistence\Repository\AttachmentRepository;
use Middag\Demo\Helpdesk\Persistence\Repository\CommentRepository;
use Middag\Demo\Helpdesk\Persistence\Repository\TagRepository;
use Middag\Demo\Helpdesk\Persistence\Repository\TicketRepository;
use Middag\Demo\Helpdesk\Shell\Moodle\Bootstrap;
use Middag\Demo\Helpdesk\Shell\Moodle\Kernel;
use Middag\Framework\Filesystem\Contract\FilesystemInterface;
use Middag\Moodle\Privacy\Contract\PrivacyRepositoryInterface;

/**
 * The privacy repository the adapter's PrivacyProvider delegates to (MDL-009).
 *
 * The help desk keeps its data at system context. The rows it ties to a
 * Moodle user id (DEMO-001, "Personal data"):
 *
 *  - the tickets the user opened (`user_id`) and the tickets whose assigned
 *    agent was the user at assignment time (`assignee_user_id`);
 *  - the comments the user wrote (`user_id`);
 *  - the files the user uploaded (`user_id`);
 *  - the agent linked to the user (`user_id`), with its name and email;
 *  - the Messenger messages that failed for good and name the user: a row
 *    names a user only when a `UserContextStamp` on it does, and every user
 *    id of its `user-context` header is tied to it, not only the last one
 *    the message ran as. The bus stamps who is acting when it sends (FW-008):
 *    an escalation that TicketHooks sends while a user opens a high or
 *    urgent ticket names that user, so its row is that user's, and so does
 *    the new-ticket mail sent while the user opens a ticket; the SLA sweep
 *    runs as system work and stamps no user, so its rows have no owner.
 *    None carries personal data in its body.
 *
 * Export writes the opened tickets and the comments whole, the tickets the
 * user was responsible of without their subject or description (they are the
 * opener's data), the uploads, the linked agent and the failed messages.
 * Delete keeps every ticket and comment in place, so the conversation of other
 * users keeps its order:
 *  - an opened ticket loses its opener, subject, description and tags, and a
 *    tag no other ticket carries goes;
 *  - a comment loses its author and text and gets the deletion mark;
 *  - the responsible goes to 0;
 *  - the linked agent stays, with user id 0, the name `[deleted]` and no email;
 *  - the user's failed messages go, and the other rows of the retry backlog
 *    stay;
 *  - after the commit, the uploads go, the row with its file, and so does the
 *    summary file of each opened ticket, which quotes its subject.
 * Customers carry a name and an email but no user id: the provider declares
 * them in its metadata, and no request reaches them by user.
 */
final readonly class HelpdeskPrivacyRepository implements PrivacyRepositoryInterface
{
    /**
     * The header the framework's CommandSerializer writes the `UserContextStamp`
     * under.
     */
    private const string USER_CONTEXT_HEADER = 'X-Message-Stamp-user-context';

    public function __construct(
        private AttachmentRepository $attachments,
        private TicketRepository $tickets,
        private CommentRepository $comments,
        private AgentRepository $agents,
        private TagRepository $tags,
        private FilesystemInterface $files,
    ) {}

    public function addContextsForUserid(int $userid, contextlist $contextlist): void
    {
        if ($userid > 0 && \in_array($userid, $this->userIds(), true)) {
            $contextlist->add_system_context();
        }
    }

    public function exportUserData(approved_contextlist $contextlist): void
    {
        if (!self::holdsSystem($contextlist->get_contextids())) {
            return;
        }

        $userid = (int) $contextlist->get_user()->id;
        $writer = writer::with_context(context_system::instance());

        $opened = array_map(static fn (Ticket $ticket): array => [
            'id' => $ticket->getId(),
            'ref' => $ticket->ref,
            'subject' => $ticket->subject,
            'body' => $ticket->body,
            'status' => $ticket->status,
            'priority' => $ticket->priority,
            'channel' => $ticket->channel,
            'created_at' => $ticket->createdAt,
            'resolved_at' => $ticket->resolvedAt,
        ], $this->tickets->openedBy($userid));

        if ($opened !== []) {
            $writer->export_data([Kernel::COMPONENT, 'tickets_opened'], (object) ['tickets' => $opened]);
        }

        $responsible = array_map(static fn (Ticket $ticket): array => [
            'id' => $ticket->getId(),
            'ref' => $ticket->ref,
            'status' => $ticket->status,
            'responsible' => true,
            'created_at' => $ticket->createdAt,
            'due_at' => $ticket->dueAt,
            'resolved_at' => $ticket->resolvedAt,
        ], $this->tickets->responsibleOf($userid));

        if ($responsible !== []) {
            $writer->export_data([Kernel::COMPONENT, 'tickets_responsible'], (object) ['tickets' => $responsible]);
        }

        $comments = array_map(static fn (Comment $comment): array => [
            'ticket' => $comment->ticketId,
            'author' => $comment->author,
            'body' => $comment->body,
            'is_internal' => $comment->isInternal,
            'created_at' => $comment->createdAt,
        ], $this->comments->writtenBy($userid));

        if ($comments !== []) {
            $writer->export_data([Kernel::COMPONENT, 'comments'], (object) ['comments' => $comments]);
        }

        $uploads = array_map(static fn (Attachment $attachment): array => [
            'ticket' => $attachment->ticketId,
            'name' => $attachment->name,
            'type' => $attachment->type,
            'size' => $attachment->size,
            'status' => $attachment->status,
            'created_at' => $attachment->createdAt,
        ], $this->attachments->uploadedBy($userid));

        if ($uploads !== []) {
            $writer->export_data([Kernel::COMPONENT, 'attachments'], (object) ['attachments' => $uploads]);
        }

        $agents = array_values(array_map(static fn (Agent $agent): array => [
            'name' => $agent->name,
            'email' => $agent->email,
            'role' => $agent->role,
            'active' => $agent->active,
        ], $this->agents->linkedTo($userid)));

        if ($agents !== []) {
            $writer->export_data([Kernel::COMPONENT, 'agent'], (object) ['agents' => $agents]);
        }

        $failed = array_map(static fn (object $row): array => [
            'body' => (string) $row->body,
            'transport' => (string) $row->transport,
            'timecreated' => (int) $row->timecreated,
        ], array_values(self::failedRows($userid)));

        if ($failed !== []) {
            $writer->export_data([Kernel::COMPONENT, 'failed_messages'], (object) ['messages' => $failed]);
        }
    }

    public function deleteDataForAllUsersInContext(context $context): void
    {
        if ((int) $context->id !== (int) context_system::instance()->id) {
            return;
        }

        foreach ($this->userIds() as $userid) {
            $this->deleteFor($userid);
        }
    }

    public function deleteDataForUser(approved_contextlist $contextlist): void
    {
        if (self::holdsSystem($contextlist->get_contextids())) {
            $this->deleteFor((int) $contextlist->get_user()->id);
        }
    }

    public function addUsersInContext(userlist $userlist): void
    {
        if ((int) $userlist->get_context()->id === (int) context_system::instance()->id) {
            $userlist->add_users($this->userIds());
        }
    }

    public function deleteDataForUsers(approved_userlist $userlist): void
    {
        if ((int) $userlist->get_context()->id !== (int) context_system::instance()->id) {
            return;
        }

        foreach ($userlist->get_userids() as $userid) {
            $this->deleteFor((int) $userid);
        }
    }

    /**
     * Every user the help desk holds data of, in ascending order.
     *
     * @return list<int>
     */
    private function userIds(): array
    {
        $ids = array_filter(
            [...$this->attachments->uploaderIds(), ...$this->tickets->userIds(), ...$this->comments->authorIds(), ...$this->agents->linkedUserIds(), ...self::failedUserIds()],
            static fn (int $id): bool => $id > 0,
        );
        $ids = array_values(array_unique($ids));
        sort($ids);

        return $ids;
    }

    /**
     * Delete one user's data (DEMO-001, "Personal data"). In one transaction:
     * the tickets and comments stay anonymised, the opened tickets lose their
     * tags and an unused tag goes, the responsible clears, the linked agent
     * loses its identity and the user's failed messages go. After the commit:
     * the uploads, the row with its file, and the summaries of the opened
     * tickets.
     */
    private function deleteFor(int $userid): void
    {
        if ($userid <= 0) {
            return;
        }

        $opened = array_map(static fn (Ticket $ticket): int => (int) $ticket->getId(), $this->tickets->openedBy($userid));

        // The summary file of each opened ticket quotes its subject. It goes
        // before the transaction: once the tickets are anonymised, a retry of
        // the request no longer finds them, so a summary left after a failed
        // delete would stay for good. A rollback that keeps the tickets only
        // loses their summaries, which the user asked to delete anyway.
        foreach ($opened as $id) {
            $path = \sprintf(TicketCreatedNotifier::SUMMARY_PATH, $id);

            if ($this->files->exists($path)) {
                $this->files->delete($path);
            }
        }

        $this->tickets->transaction(function () use ($userid, $opened): void {
            $this->comments->anonymiseWrittenBy($userid, time());
            $this->tickets->anonymiseOpenedBy($userid);
            // The tags the opener typed: the ticket's pivot rows go with the
            // column, and a tag no other ticket carries goes with them.
            $typed = [];
            foreach ($opened as $id) {
                $typed = [...$typed, ...$this->tags->idsOfTicket($id)];
                $this->tags->syncTicket($id, null);
            }

            $this->tags->deleteUnused($typed);
            $this->tickets->unassignUser($userid);
            $this->agents->unlinkUser($userid);
            self::deleteFailedRows($userid);
        });

        // The uploads go after the commit: a rollback cannot bring a file
        // back, and a retry finds them again by their user id.
        $this->attachments->deleteUploadedBy($this->files, $userid);
    }

    /**
     * The failed messages in which the user appears. A failed row keeps the
     * envelope the framework's CommandSerializer wrote: the body is the
     * command's payload (the escalation's ticket id, priority and reason, or
     * the new-ticket mail's ticket id; no personal data), and the headers carry the `user-context` stamps when
     * the dispatcher added one (FW-008). A row without that stamp belongs to
     * no user. Each call reads the whole table: a delete in the system
     * context reads it once per user, which a demo's retry backlog affords.
     *
     * @return array<int, object>
     */
    private static function failedRows(int $userid): array
    {
        global $DB;

        $rows = [];
        foreach ($DB->get_records(Bootstrap::FAILURE_TABLE, null, 'id', 'id, body, headers, transport, timecreated') as $id => $row) {
            if (\in_array($userid, self::stampedUserIds((string) $row->headers), true)) {
                $rows[(int) $id] = $row;
            }
        }

        return $rows;
    }

    /**
     * @return list<int>
     */
    private static function failedUserIds(): array
    {
        global $DB;

        $ids = [];
        foreach ($DB->get_records(Bootstrap::FAILURE_TABLE, null, 'id', 'id, headers') as $row) {
            foreach (self::stampedUserIds((string) $row->headers) as $id) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    private static function deleteFailedRows(int $userid): void
    {
        global $DB;

        $ids = array_keys(self::failedRows($userid));
        if ($ids !== []) {
            $DB->delete_records_list(Bootstrap::FAILURE_TABLE, 'id', $ids);
        }
    }

    /**
     * The user ids of every `user-context` stamp in a failed row's headers.
     * The runtime runs the message as the last one (`AdhocUserId`), but an
     * earlier stamp names a user too, so the row is that user's data as well:
     * it is exported to and deleted for every user a stamp names. An id is
     * read as the adapter reads it (MDL-027, item 5): an integer above zero,
     * or a decimal string matching `^[1-9][0-9]*$` that fits a PHP integer;
     * anything else names no user.
     *
     * @return list<int>
     */
    private static function stampedUserIds(string $headers): array
    {
        $decoded = json_decode($headers, true);
        $stamps = \is_array($decoded) && \is_string($decoded[self::USER_CONTEXT_HEADER] ?? null)
            ? json_decode($decoded[self::USER_CONTEXT_HEADER], true)
            : null;
        if (!\is_array($stamps) || !array_is_list($stamps)) {
            return [];
        }

        $ids = [];
        foreach ($stamps as $stamp) {
            $id = self::userId(\is_array($stamp) ? ($stamp['userId'] ?? null) : null);
            if ($id !== null && !\in_array($id, $ids, true)) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    private static function userId(mixed $userId): ?int
    {
        if (\is_int($userId)) {
            return $userId > 0 ? $userId : null;
        }

        if (!\is_string($userId) || 1 !== preg_match('/^[1-9][0-9]*$/', $userId)) {
            return null;
        }

        $id = filter_var($userId, FILTER_VALIDATE_INT);

        return \is_int($id) ? $id : null;
    }

    /**
     * @param array<int|string> $contextids
     */
    private static function holdsSystem(array $contextids): bool
    {
        return \in_array((int) context_system::instance()->id, array_map(\intval(...), $contextids), true);
    }
}
