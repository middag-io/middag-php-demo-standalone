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

namespace Middag\Demo\Helpdesk\Command;

use Middag\Demo\Helpdesk\Entity\Comment;
use Middag\Demo\Helpdesk\Persistence\Repository\CommentRepository;
use Middag\Framework\Kernel\Contract\HookManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Handler for {@see AddCommentCommand}. Appends a comment to the ticket feed through
 * CommentRepository. Fires `demo.comment.added`.
 */
#[AsMessageHandler]
final readonly class AddCommentCommandHandler
{
    public function __construct(
        private LoggerInterface $logger,
        private HookManagerInterface $hooks,
        private CommentRepository $comments,
    ) {}

    public function __invoke(AddCommentCommand $command): int
    {
        $id = (int) $this->comments->store(new Comment(
            id: null,
            ticketId: $command->ticketId,
            author: $command->author,
            body: $command->body,
            isInternal: $command->isInternal,
            createdAt: time(),
            userId: $command->userId,
        ));
        $this->logger->info('AddCommentCommand handled', ['id' => $id, 'ticket' => $command->ticketId]);
        $this->hooks->doAction('demo.comment.added', $command->ticketId, $id);

        return $id;
    }
}
