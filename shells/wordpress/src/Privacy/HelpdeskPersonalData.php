<?php

// SPDX-License-Identifier: GPL-2.0-or-later
// SPDX-FileCopyrightText: 2026 MIDDAG

declare(strict_types=1);

/**
 * middag-io/demo-helpdesk-wordpress — the MIDDAG help desk as a WordPress plugin.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     GPL-2.0-or-later
 */

namespace Middag\Demo\Helpdesk\Shell\WordPress\Privacy;

use Middag\Demo\Helpdesk\Entity\Agent;
use Middag\Demo\Helpdesk\Entity\Comment;
use Middag\Demo\Helpdesk\Entity\Ticket;
use Middag\Demo\Helpdesk\Notification\TicketCreatedNotifier;
use Middag\Demo\Helpdesk\Persistence\Repository\AgentRepository;
use Middag\Demo\Helpdesk\Persistence\Repository\AttachmentRepository;
use Middag\Demo\Helpdesk\Persistence\Repository\CommentRepository;
use Middag\Demo\Helpdesk\Persistence\Repository\TagRepository;
use Middag\Demo\Helpdesk\Persistence\Repository\TicketRepository;
use Middag\Demo\Helpdesk\Security\SuperviseCapability;
use Middag\Framework\Filesystem\Contract\FilesystemInterface;
use Middag\Framework\Http\Attribute\Auth;
use Middag\WordPress\Privacy\Contract\PersonalDataProviderInterface;
use WP_User;

/**
 * The help desk's exporter and eraser in WordPress's personal data tools
 * (Tools > Export / Erase Personal Data), registered through the adapter's
 * PrivacyRegistrar. The same reach as the Moodle shell's privacy repository
 * (DEMO-001, "Personal data"), over the same repositories:
 *
 *  - the tickets the user opened, and the tickets the user was responsible of
 *    (without their subject or description, which are the opener's data);
 *  - the comments the user wrote;
 *  - the files the user uploaded;
 *  - the agent linked to the user.
 *
 * Erasure keeps every ticket and comment in place, so the conversation of
 * other users keeps its order: an opened ticket loses its opener, subject,
 * description and tags (a tag no other ticket carries goes); a comment loses
 * its author and text and gets the deletion mark; the responsible goes to 0;
 * the linked agent stays with user id 0, the name `[deleted]` and no email.
 * The summary file of each opened ticket, which quotes its subject, goes
 * before the transaction; the uploads, the row with its file, go after the
 * commit, where a retry still finds them by user id.
 *
 * Both actions ask `helpdesk:supervise` (WP-008, rule 24), on top of the
 * privacy capability and nonce WordPress checks first. The help desk of a
 * demo holds few rows per user, so each request is answered on its first
 * page. The kernel resolves it only when WordPress asks for the exporters or
 * the erasers.
 */
final readonly class HelpdeskPersonalData implements PersonalDataProviderInterface
{
    public const string KEY = 'middag-helpdesk';

    public function __construct(
        private AttachmentRepository $attachments,
        private TicketRepository $tickets,
        private CommentRepository $comments,
        private AgentRepository $agents,
        private TagRepository $tags,
        private FilesystemInterface $files,
    ) {}

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return 'MIDDAG Help Desk';
    }

    #[Auth(capabilities: [SuperviseCapability::KEY])]
    public function export(string $email, int $page): array
    {
        $userId = $this->userId($email);

        if ($userId === null) {
            return ['data' => [], 'done' => true];
        }

        $items = [];

        foreach ($this->tickets->openedBy($userId) as $ticket) {
            $items[] = $this->item('middag-helpdesk-tickets-opened', 'Help desk: tickets opened', 'ticket-' . $ticket->getId(), [
                'Reference' => $ticket->ref,
                'Subject' => $ticket->subject,
                'Description' => $ticket->body,
                'Status' => $ticket->status,
                'Priority' => $ticket->priority,
                'Channel' => $ticket->channel,
                'Created at' => $ticket->createdAt,
                'Resolved at' => $ticket->resolvedAt,
            ]);
        }

        foreach ($this->tickets->responsibleOf($userId) as $ticket) {
            $items[] = $this->item('middag-helpdesk-tickets-responsible', 'Help desk: tickets as responsible', 'responsible-' . $ticket->getId(), [
                'Reference' => $ticket->ref,
                'Status' => $ticket->status,
                'Created at' => $ticket->createdAt,
                'Due at' => $ticket->dueAt,
                'Resolved at' => $ticket->resolvedAt,
            ]);
        }

        foreach ($this->comments->writtenBy($userId) as $comment) {
            $items[] = $this->item('middag-helpdesk-comments', 'Help desk: comments', 'comment-' . $comment->getId(), [
                'Ticket' => $comment->ticketId,
                'Author' => $comment->author,
                'Comment' => $comment->body,
                'Internal' => $comment->isInternal ? 'yes' : 'no',
                'Created at' => $comment->createdAt,
            ]);
        }

        foreach ($this->attachments->uploadedBy($userId) as $attachment) {
            $items[] = $this->item('middag-helpdesk-attachments', 'Help desk: uploaded files', 'attachment-' . $attachment->getId(), [
                'Ticket' => $attachment->ticketId,
                'Name' => $attachment->name,
                'Type' => $attachment->type,
                'Size' => $attachment->size,
                'Status' => $attachment->status,
                'Created at' => $attachment->createdAt,
            ]);
        }

        foreach ($this->agents->linkedTo($userId) as $agent) {
            $items[] = $this->item('middag-helpdesk-agent', 'Help desk: agent', 'agent-' . $agent->getId(), [
                'Name' => $agent->name,
                'Email' => $agent->email,
                'Role' => $agent->role,
                'Active' => $agent->active ? 'yes' : 'no',
            ]);
        }

        return ['data' => $items, 'done' => true];
    }

    #[Auth(capabilities: [SuperviseCapability::KEY])]
    public function erase(string $email, int $page): array
    {
        $userId = $this->userId($email);

        if ($userId === null) {
            return ['items_removed' => false, 'items_retained' => false, 'messages' => [], 'done' => true];
        }

        $opened = array_map(static fn (Ticket $ticket): int => (int) $ticket->getId(), $this->tickets->openedBy($userId));
        $held = $opened !== []
            || $this->tickets->responsibleOf($userId) !== []
            || $this->comments->writtenBy($userId) !== []
            || $this->agents->linkedTo($userId) !== [];
        // The summary file of each opened ticket quotes its subject. It goes
        // before the transaction: once the tickets are anonymised, a retry of
        // the request no longer finds them, so a summary left after a failed
        // delete would stay for good. A rollback that keeps the tickets only
        // loses their summaries, which the requester asked to delete anyway.
        foreach ($opened as $id) {
            $path = \sprintf(TicketCreatedNotifier::SUMMARY_PATH, $id);

            if ($this->files->exists($path)) {
                $this->files->delete($path);
            }
        }

        $this->tickets->transaction(function () use ($userId, $opened): void {
            $this->comments->anonymiseWrittenBy($userId, time());
            $this->tickets->anonymiseOpenedBy($userId);
            // The tags the opener typed go with the ticket's pivot rows, and a
            // tag no other ticket carries goes with them.
            $typed = [];

            foreach ($opened as $id) {
                $typed = [...$typed, ...$this->tags->idsOfTicket($id)];
                $this->tags->syncTicket($id, null);
            }

            $this->tags->deleteUnused($typed);
            $this->tickets->unassignUser($userId);
            $this->agents->unlinkUser($userId);
        });

        // The uploads go after the commit: a rollback cannot bring a file
        // back, and a retry finds them again by their user id.
        $removed = $this->attachments->deleteUploadedBy($this->files, $userId);

        return [
            'items_removed' => $held || $removed > 0,
            'items_retained' => $held,
            'messages' => $held ? ['The help desk keeps the tickets and comments of this user, without their author or text, so the conversations of other users stay readable.'] : [],
            'done' => true,
        ];
    }

    private function userId(string $email): ?int
    {
        $user = get_user_by('email', $email);

        return $user instanceof WP_User && $user->ID > 0 ? $user->ID : null;
    }

    /**
     * @param array<string, mixed> $values
     *
     * @return array{group_id: string, group_label: string, item_id: string, data: list<array{name: string, value: mixed}>}
     */
    private function item(string $group, string $label, string $id, array $values): array
    {
        $data = [];

        foreach ($values as $name => $value) {
            $data[] = ['name' => $name, 'value' => $value];
        }

        return ['group_id' => $group, 'group_label' => $label, 'item_id' => $id, 'data' => $data];
    }
}
