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

use Middag\Demo\Helpdesk\Command\AddCommentCommand;
use Middag\Demo\Helpdesk\Command\CreateTicketCommand;
use Middag\Demo\Helpdesk\Command\UpdateTicketCommand;
use Middag\Demo\Helpdesk\Entity\Agent;
use Middag\Demo\Helpdesk\Entity\Comment;
use Middag\Demo\Helpdesk\Entity\Ticket;
use Middag\Demo\Helpdesk\Persistence\Repository\AgentRepository;
use Middag\Demo\Helpdesk\Persistence\Repository\CommentRepository;
use Middag\Demo\Helpdesk\Persistence\Repository\TicketRepository;
use Middag\Demo\Helpdesk\Tests\Support\DemoTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;

/**
 * The user ids the domain keeps for a host's privacy request (DEMO-001,
 * "Personal data"): who opened a ticket, the user of its agent at assignment
 * time, who wrote a comment; and the anonymisation that keeps the
 * conversation of the other users in place.
 *
 * @internal
 */
#[CoversNothing]
final class PersonalDataTest extends DemoTestCase
{
    private const int ALICE = 9_101;

    private const int BRUNO = 9_102;

    #[Test]
    public function aTicketKeepsItsOpenerAndTheUserOfTheAgentAtAssignmentTime(): void
    {
        $agent = $this->agent(self::BRUNO);
        $id = $this->createTicket(self::ALICE, $agent);

        $ticket = $this->tickets()->get($id);
        self::assertSame(self::ALICE, $ticket->userId);
        self::assertSame(self::BRUNO, $ticket->assigneeUserId);

        // A later change of the agent's user leaves the ticket as it was.
        $this->service(AgentRepository::class)->unlinkUser(self::BRUNO);
        $this->updateTicket($id, $agent);
        self::assertSame(self::BRUNO, $this->tickets()->get($id)->assigneeUserId, 'the same agent: the responsible stays');

        // A new assignment copies the agent's user of now.
        $other = $this->agent(0);
        $this->updateTicket($id, $other);
        self::assertSame(0, $this->tickets()->get($id)->assigneeUserId);
        $this->updateTicket($id, null);
        self::assertSame(0, $this->tickets()->get($id)->assigneeUserId);
    }

    #[Test]
    public function aCommentKeepsItsAuthor(): void
    {
        $id = $this->createTicket(self::ALICE, null);
        $this->addComment($id, 'Alice', 'Hello', self::ALICE);

        self::assertSame([self::ALICE], array_map(static fn (Comment $c): int => $c->userId, $this->comments()->writtenBy(self::ALICE)));
        self::assertContains(self::ALICE, $this->comments()->authorIds());
    }

    #[Test]
    public function anonymisingOneUserKeepsTheRowsInPlaceAndLeavesTheOtherUserIntact(): void
    {
        $bruno = $this->agent(self::BRUNO);
        $alices = $this->createTicket(self::ALICE, $bruno);
        $brunos = $this->createTicket(self::BRUNO, null);
        $this->addComment($alices, 'Alice', 'Mine', self::ALICE);
        $this->addComment($alices, 'Bruno', 'Reply', self::BRUNO);
        $this->addComment($brunos, 'Alice', 'Also mine', self::ALICE);

        self::assertSame(2, $this->comments()->anonymiseWrittenBy(self::ALICE, 5_000));
        self::assertSame(1, $this->tickets()->anonymiseOpenedBy(self::ALICE));
        self::assertSame(0, $this->tickets()->unassignUser(self::ALICE));

        // Alice: nothing of hers is left, and each row stays where it was.
        self::assertSame([], $this->tickets()->openedBy(self::ALICE));
        self::assertSame([], $this->comments()->writtenBy(self::ALICE));
        $ticket = $this->tickets()->get($alices);
        self::assertSame(TicketRepository::DELETED_SUBJECT, $ticket->subject);
        self::assertNull($ticket->body);
        self::assertNull($ticket->tags, 'the tags the opener typed go');
        self::assertSame(0, $ticket->userId);
        $feed = $this->comments()->forTicket($alices);
        self::assertSame([true, false], array_map(static fn (Comment $c): bool => $c->isDeleted(), $feed), 'the order of the conversation stays');
        self::assertSame(['', ''], [$feed[0]->author, $feed[0]->body]);
        self::assertSame(5_000, $feed[0]->deletedAt);

        // Bruno: his ticket, his comment and his responsibility are untouched.
        self::assertSame(self::BRUNO, $ticket->assigneeUserId);
        self::assertSame(['Reply'], array_map(static fn (Comment $c): string => $c->body, $this->comments()->writtenBy(self::BRUNO)));
        self::assertSame([$brunos], array_map(static fn (Ticket $t): ?int => $t->getId(), $this->tickets()->openedBy(self::BRUNO)));
        self::assertNotSame(TicketRepository::DELETED_SUBJECT, $this->tickets()->get($brunos)->subject);

        // Then Bruno as the responsible and as the agent's user.
        self::assertSame(1, $this->tickets()->unassignUser(self::BRUNO));
        self::assertSame(0, $this->tickets()->get($alices)->assigneeUserId);
        self::assertSame($bruno, $this->tickets()->get($alices)->agentId, 'the assigned agent stays');
        self::assertSame([$bruno], array_map(static fn (Agent $agent): ?int => $agent->getId(), $this->service(AgentRepository::class)->linkedTo(self::BRUNO)));
        self::assertSame(1, $this->service(AgentRepository::class)->unlinkUser(self::BRUNO));
        self::assertNotContains(self::BRUNO, $this->service(AgentRepository::class)->linkedUserIds());
        self::assertSame([], $this->service(AgentRepository::class)->linkedTo(self::BRUNO));
        $agent = $this->service(AgentRepository::class)->find($bruno);
        self::assertInstanceOf(Agent::class, $agent);
        self::assertSame([AgentRepository::DELETED_NAME, ''], [$agent->name, $agent->email], "the agent's identity goes with the link");
    }

    #[Test]
    public function theUserListsHoldEveryOpenerResponsibleAndAuthorOnce(): void
    {
        $id = $this->createTicket(self::ALICE, $this->agent(self::BRUNO));
        $this->addComment($id, 'Alice', 'One', self::ALICE);
        $this->addComment($id, 'Alice', 'Two', self::ALICE);

        $tickets = $this->tickets()->userIds();
        self::assertContains(self::ALICE, $tickets);
        self::assertContains(self::BRUNO, $tickets);
        self::assertNotContains(0, $tickets);
        self::assertSame(array_values(array_unique($tickets)), $tickets);
        self::assertSame([self::ALICE], array_values(array_intersect($this->comments()->authorIds(), [self::ALICE, self::BRUNO])));
        self::assertContains(self::BRUNO, $this->service(AgentRepository::class)->linkedUserIds());
    }

    private function agent(int $userId): int
    {
        $agents = $this->service(AgentRepository::class);
        $agents->save(new Agent(id: null, name: 'Agent ' . $userId . bin2hex(random_bytes(2)), email: 'agent' . $userId . '@example.test', createdAt: time(), userId: $userId));

        $ids = array_map(static fn (Agent $a): ?int => $a->getId(), $agents->latest());

        return (int) max($ids);
    }

    private function createTicket(int $userId, ?int $agentId): int
    {
        $envelope = $this->bus()->dispatch(new CreateTicketCommand(subject: 'Printer jam', body: 'It jams.', customerId: 1, agentId: $agentId, tags: 'printer,urgent', userId: $userId));

        return (int) $envelope->last(HandledStamp::class)?->getResult();
    }

    private function updateTicket(int $id, ?int $agentId): void
    {
        $ticket = $this->tickets()->get($id);
        $this->bus()->dispatch(new UpdateTicketCommand(id: $id, subject: $ticket->subject, body: $ticket->body, priority: $ticket->priority, channel: $ticket->channel, agentId: $agentId));
    }

    private function addComment(int $ticketId, string $author, string $body, int $userId): void
    {
        $this->bus()->dispatch(new AddCommentCommand($ticketId, $author, $body, userId: $userId));
    }

    private function bus(): MessageBusInterface
    {
        return $this->service(MessageBusInterface::class);
    }

    private function tickets(): TicketRepository
    {
        return $this->service(TicketRepository::class);
    }

    private function comments(): CommentRepository
    {
        return $this->service(CommentRepository::class);
    }
}
