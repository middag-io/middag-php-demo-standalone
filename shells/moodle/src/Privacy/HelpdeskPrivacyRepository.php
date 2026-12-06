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
use Middag\Demo\Helpdesk\Entity\Attachment;
use Middag\Demo\Helpdesk\Persistence\Repository\AttachmentRepository;
use Middag\Demo\Helpdesk\Shell\Moodle\Kernel;
use Middag\Framework\Filesystem\Contract\FilesystemInterface;
use Middag\Moodle\Privacy\Contract\PrivacyRepositoryInterface;

/**
 * The privacy repository the adapter's PrivacyProvider delegates to (MDL-009).
 *
 * The help desk keeps its data at system context. The rows it ties to a
 * Moodle user id are the uploads of helpdesk attachments (`user_id`): this
 * repository lists, exports and deletes them through the domain repository,
 * the file with the row. Tickets and comments name a customer and an author,
 * which the provider declares in its metadata; neither carries a Moodle user
 * id, so no request reaches them by user.
 */
final readonly class HelpdeskPrivacyRepository implements PrivacyRepositoryInterface
{
    public function __construct(
        private AttachmentRepository $attachments,
        private FilesystemInterface $files,
    ) {}

    public function addContextsForUserid(int $userid, contextlist $contextlist): void
    {
        if ($this->attachments->uploadedBy($userid) !== []) {
            $contextlist->add_system_context();
        }
    }

    public function exportUserData(approved_contextlist $contextlist): void
    {
        if (!self::holdsSystem($contextlist->get_contextids())) {
            return;
        }

        $uploads = array_map(static fn (Attachment $attachment): array => [
            'ticket' => $attachment->ticketId,
            'name' => $attachment->name,
            'type' => $attachment->type,
            'size' => $attachment->size,
            'status' => $attachment->status,
            'created_at' => $attachment->createdAt,
        ], $this->attachments->uploadedBy((int) $contextlist->get_user()->id));

        if ($uploads === []) {
            return;
        }

        writer::with_context(context_system::instance())
            ->export_data([Kernel::COMPONENT, 'attachments'], (object) ['attachments' => $uploads]);
    }

    public function deleteDataForAllUsersInContext(context $context): void
    {
        if ((int) $context->id !== (int) context_system::instance()->id) {
            return;
        }

        foreach ($this->attachments->uploaderIds() as $userid) {
            $this->attachments->deleteUploadedBy($this->files, $userid);
        }
    }

    public function deleteDataForUser(approved_contextlist $contextlist): void
    {
        if (self::holdsSystem($contextlist->get_contextids())) {
            $this->attachments->deleteUploadedBy($this->files, (int) $contextlist->get_user()->id);
        }
    }

    public function addUsersInContext(userlist $userlist): void
    {
        if ((int) $userlist->get_context()->id === (int) context_system::instance()->id) {
            $userlist->add_users($this->attachments->uploaderIds());
        }
    }

    public function deleteDataForUsers(approved_userlist $userlist): void
    {
        if ((int) $userlist->get_context()->id !== (int) context_system::instance()->id) {
            return;
        }

        foreach ($userlist->get_userids() as $userid) {
            $this->attachments->deleteUploadedBy($this->files, (int) $userid);
        }
    }

    /**
     * @param array<int|string> $contextids
     */
    private static function holdsSystem(array $contextids): bool
    {
        return \in_array((int) context_system::instance()->id, array_map(\intval(...), $contextids), true);
    }
}
