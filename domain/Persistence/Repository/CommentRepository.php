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

/**
 * Repository of the ticket comments, over the active-record model of
 * `helpdesk_comments` (its cast trims the author).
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

    protected function table(): string
    {
        return 'helpdesk_comments';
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
