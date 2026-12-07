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

use Middag\Demo\Helpdesk\Entity\Comment;
use Middag\Demo\Helpdesk\Persistence\Mapper\CommentMapper;
use Middag\Demo\Helpdesk\Persistence\Model\Comment as CommentModel;
use Middag\Framework\Persistence\Contract\MapperInterface;
use Middag\Framework\Shared\Enum\Operator;

/**
 * Repository of the ticket comments, over the active-record model of
 * `comments` (its cast trims the author).
 *
 * @extends ModelRepository<Comment>
 */
final class CommentRepository extends ModelRepository
{
    /**
     * The comments of a ticket, oldest first.
     *
     * @return list<Comment>
     */
    public function forTicket(int $ticketId): array
    {
        return $this->toEntities($this->modelQuery()->where('ticket_id', $ticketId)->orderBy('created_at', 'asc')->orderBy('id', 'asc')->get());
    }

    /**
     * The comments this user wrote, oldest first: the personal data a host's
     * privacy request reads.
     *
     * @return list<Comment>
     */
    public function writtenBy(int $userId): array
    {
        return $this->toEntities($this->modelQuery()->where('user_id', $userId)->orderBy('id', 'asc')->get());
    }

    /**
     * The users who wrote a comment, in ascending order.
     *
     * @return list<int>
     */
    public function authorIds(): array
    {
        $ids = [];

        foreach ($this->query()->select('user_id')->distinct()->where('user_id', Operator::Gt, 0)->get() as $row) {
            $ids[(int) $row['user_id']] = (int) $row['user_id'];
        }

        ksort($ids);

        return array_values($ids);
    }

    /**
     * Anonymise the comments this user wrote, for the host's privacy request:
     * each comment keeps its place in the ticket's conversation, loses its
     * author and text, and carries the deletion mark. Returns how many
     * comments changed.
     */
    public function anonymiseWrittenBy(int $userId, int $now): int
    {
        return $this->query()->where('user_id', Operator::Eq, $userId)->update(['user_id' => 0, 'author' => '', 'body' => null, 'deleted_at' => $now]);
    }

    protected function table(): string
    {
        return 'comments';
    }

    /** @return MapperInterface<Comment> */
    protected function mapper(): MapperInterface
    {
        return new CommentMapper();
    }

    protected function newModel(): CommentModel
    {
        return new CommentModel();
    }
}
