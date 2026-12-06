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

namespace Middag\Demo\Helpdesk\Persistence\Repository;

use Middag\Demo\Helpdesk\Entity\Attachment;
use Middag\Demo\Helpdesk\Persistence\Mapper\AttachmentMapper;
use Middag\Demo\Helpdesk\Persistence\Model\Attachment as AttachmentModel;
use Middag\Demo\Helpdesk\Persistence\Model\UnexpiredUploadScope;
use Middag\Framework\Filesystem\Contract\FilesystemInterface;
use Middag\Framework\Persistence\Contract\MapperInterface;

/**
 * Repository of the ticket attachments, over the active-record model of
 * `helpdesk_attachments`. Its global scope hides a pending upload once it
 * has expired, so every read here skips one, except the purge.
 *
 * @extends ModelRepository<Attachment>
 */
final class AttachmentRepository extends ModelRepository
{
    /**
     * The ticket's pending upload with this token, made by this user, or null.
     * The token is checked against its pattern first, so a malformed value never
     * reaches a query or a file path; a token alone, without its uploader, finds
     * nothing.
     */
    public function findPending(int $ticketId, int $userId, string $token): ?Attachment
    {
        if (preg_match(Attachment::TOKEN_PATTERN, $token) !== 1) {
            return null;
        }

        $model = $this->modelQuery()->where('token', $token)->first();
        $attachment = $model instanceof AttachmentModel ? $this->toEntity($model) : null;

        return $attachment instanceof Attachment
            && $attachment->ticketId === $ticketId
            && $attachment->userId === $userId
            && $attachment->status === Attachment::PENDING ? $attachment : null;
    }

    /**
     * Delete every pending upload older than {@see Attachment::PENDING_TTL}: the
     * row and its file. A file already gone is skipped. Returns how many were
     * purged.
     */
    public function purgeStale(FilesystemInterface $files, int $now): int
    {
        $stale = $this->newModel()->newQuery()
            ->withoutGlobalScope(UnexpiredUploadScope::class)
            ->where('status', Attachment::PENDING)
            ->where('created_at', '<', $now - Attachment::PENDING_TTL)
            ->get();

        foreach ($stale as $model) {
            $path = $this->toEntity($model)->path();
            if ($files->exists($path)) {
                $files->delete($path);
            }
            $model->delete();
        }

        return \count($stale);
    }

    /** How many pending uploads this user holds. */
    public function pendingCount(int $userId): int
    {
        return $this->modelQuery()->where('status', Attachment::PENDING)->where('user_id', $userId)->count();
    }

    /** How many files are attached to this ticket. */
    public function attachedCount(int $ticketId): int
    {
        return $this->modelQuery()->where('status', Attachment::ATTACHED)->where('ticket_id', $ticketId)->count();
    }

    /**
     * The ticket's attached files, oldest first.
     *
     * @return list<Attachment>
     */
    public function attachedTo(int $ticketId): array
    {
        $attachments = $this->toEntities($this->modelQuery()->where('ticket_id', $ticketId)->orderBy('id', 'asc')->get());

        return array_values(array_filter($attachments, static fn (Attachment $a): bool => $a->status === Attachment::ATTACHED));
    }

    /**
     * Every upload this user made, attached, pending or expired, oldest first:
     * the personal data a host's privacy request reads.
     *
     * @return list<Attachment>
     */
    public function uploadedBy(int $userId): array
    {
        return $this->toEntities($this->newModel()->newQuery()
            ->withoutGlobalScope(UnexpiredUploadScope::class)
            ->where('user_id', $userId)
            ->orderBy('id', 'asc')
            ->get());
    }

    /**
     * The ids of the users who uploaded a file, in ascending order.
     *
     * @return list<int>
     */
    public function uploaderIds(): array
    {
        $ids = [];

        foreach ($this->toEntities($this->newModel()->newQuery()->withoutGlobalScope(UnexpiredUploadScope::class)->get()) as $attachment) {
            $ids[$attachment->userId] = $attachment->userId;
        }

        ksort($ids);

        return array_values($ids);
    }

    /**
     * Delete every upload of this user, the row and its file, for a host's
     * privacy request. A file already gone is skipped. Returns how many rows
     * were deleted.
     */
    public function deleteUploadedBy(FilesystemInterface $files, int $userId): int
    {
        $uploads = $this->newModel()->newQuery()
            ->withoutGlobalScope(UnexpiredUploadScope::class)
            ->where('user_id', $userId)
            ->get();

        foreach ($uploads as $model) {
            $path = $this->toEntity($model)->path();
            if ($files->exists($path)) {
                $files->delete($path);
            }
            $model->delete();
        }

        return \count($uploads);
    }

    protected function table(): string
    {
        return 'helpdesk_attachments';
    }

    /** @return MapperInterface<Attachment> */
    protected function mapper(): MapperInterface
    {
        return new AttachmentMapper();
    }

    protected function newModel(): AttachmentModel
    {
        return new AttachmentModel();
    }
}
