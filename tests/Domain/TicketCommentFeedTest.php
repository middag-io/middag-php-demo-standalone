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

namespace Middag\Demo\Helpdesk\Tests\Domain;

use Middag\Demo\Helpdesk\Entity\Comment;
use Middag\Demo\Helpdesk\Persistence\Model\Comment as CommentModel;
use Middag\Demo\Helpdesk\Persistence\Model\Ticket as TicketModel;
use Middag\Demo\Helpdesk\Persistence\Repository\TicketRepository;
use Middag\Demo\Helpdesk\Tests\Support\DemoTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;

/**
 * The comment feed of a ticket holds that ticket's comments only, oldest
 * first, whatever the other tickets hold.
 *
 * @internal
 */
#[CoversClass(TicketRepository::class)]
final class TicketCommentFeedTest extends DemoTestCase
{
    #[Test]
    public function aTicketsFeedHoldsOnlyItsOwnCommentsOldestFirst(): void
    {
        $first = $this->ticket('First');
        $second = $this->ticket('Second');
        $this->comment($first, 'first, later', 200);
        $this->comment($second, 'second', 150);
        $this->comment($first, 'first, earlier', 100);

        $feed = $this->service(TicketRepository::class)->comments($first);

        self::assertSame(['first, earlier', 'first, later'], array_map(static fn (Comment $comment): string => $comment->body, $feed));
    }

    private function ticket(string $subject): int
    {
        $ticket = new TicketModel(['subject' => $subject, 'status' => 'open', 'priority' => 'normal', 'channel' => 'web', 'customer_id' => 1, 'created_at' => time()]);
        $ticket->save();

        return (int) $ticket->getKey();
    }

    private function comment(int $ticketId, string $body, int $createdAt): void
    {
        (new CommentModel(['ticket_id' => $ticketId, 'author' => 'Agent', 'body' => $body, 'is_internal' => 0, 'created_at' => $createdAt]))->save();
    }
}
