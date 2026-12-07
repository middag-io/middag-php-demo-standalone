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
 *  - the agent linked to the user (`user_id`).
 *
 * Export writes the opened tickets and the comments whole, the tickets the
 * user was responsible of without their subject or description (they are the
 * opener's data), the uploads and the agent link. Delete keeps every ticket
 * and comment in place, so the conversation of other users keeps its order:
 * an opened ticket loses its opener, subject and description, a comment its
 * author and text and gets the deletion mark, the responsible and the agent
 * link go to 0; the uploads go, the row with its file, and so does the summary
 * file of each opened ticket, which quotes its subject. Customers and agents
 * carry a name and an email but no user id: the provider declares them in its
 * metadata, and no request reaches them by user.
 */
final readonly class HelpdeskPrivacyRepository implements PrivacyRepositoryInterface
{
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
            [...$this->attachments->uploaderIds(), ...$this->tickets->userIds(), ...$this->comments->authorIds(), ...$this->agents->linkedUserIds()],
            static fn (int $id): bool => $id > 0,
        );
        $ids = array_values(array_unique($ids));
        sort($ids);

        return $ids;
    }

    /**
     * Delete one user's data: the tickets and comments stay anonymised and the
     * responsible and the agent link clear, in one transaction; then the
     * uploads go, the row with its file.
     */
    private function deleteFor(int $userid): void
    {
        if ($userid <= 0) {
            return;
        }

        $opened = array_map(static fn (Ticket $ticket): int => (int) $ticket->getId(), $this->tickets->openedBy($userid));
        // The summary file of each opened ticket quotes its subject.
        $summaries = array_map(static fn (int $id): string => \sprintf(TicketCreatedNotifier::SUMMARY_PATH, $id), $opened);

        $this->tickets->transaction(function () use ($userid, $opened): void {
            $this->comments->anonymiseWrittenBy($userid, time());
            $this->tickets->anonymiseOpenedBy($userid);
            // The tags the opener typed: the ticket's pivot rows go with the column.
            foreach ($opened as $id) {
                $this->tags->syncTicket($id, null);
            }
            $this->tickets->unassignUser($userid);
            $this->agents->unlinkUser($userid);
            $this->purgeFailedMessages();
        });

        // The files go after the commit: a rollback cannot bring a file back.
        $this->attachments->deleteUploadedBy($this->files, $userid);

        foreach ($summaries as $path) {
            if ($this->files->exists($path)) {
                $this->files->delete($path);
            }
        }
    }

    /**
     * Empty the Messenger failure table: a message that failed for good keeps
     * its body and headers (a new-ticket mail quotes the subject), and no
     * column ties a row to a user, so a privacy delete removes every row. The
     * table is the plugin's retry backlog, not its record (MDL-027).
     */
    private function purgeFailedMessages(): void
    {
        global $DB;

        $DB->delete_records(Bootstrap::FAILURE_TABLE);
    }

    /**
     * @param array<int|string> $contextids
     */
    private static function holdsSystem(array $contextids): bool
    {
        return \in_array((int) context_system::instance()->id, array_map(\intval(...), $contextids), true);
    }
}
