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

namespace Middag\Demo\Helpdesk\Tests;

use Middag\Demo\Helpdesk\Command\CreateTicketCommand;
use Middag\Demo\Helpdesk\Command\EscalateSlaCommand;
use Middag\Demo\Helpdesk\Command\EscalateSlaCommandHandler;
use Middag\Demo\Helpdesk\Command\TicketNotSavedException;
use Middag\Demo\Helpdesk\Persistence\Model\Comment;
use Middag\Demo\Helpdesk\Persistence\Model\Ticket;
use Middag\Demo\Helpdesk\Persistence\Repository\CommentRepository;
use Middag\Demo\Helpdesk\Persistence\Repository\TicketRepository;
use Middag\Demo\Helpdesk\Schedule\SweepSlaCommand;
use Middag\Demo\Helpdesk\Tests\Support\DemoTestCase;
use Middag\Framework\Bus\Context\UserContextStamp;
use Middag\Framework\Database\Contract\ConnectionAdapterInterface;
use Middag\Framework\Database\Contract\SqlDialectInterface;
use Middag\Framework\Database\Enum\Capability;
use Middag\Framework\Kernel\Contract\HookManagerInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;
use Symfony\Component\Messenger\Transport\Receiver\ReceiverInterface;

/**
 * Async SLA escalation: creating a high/urgent ticket fires `demo.ticket.created`,
 * whose TicketHooks listener ENQUEUES an EscalateSlaCommand (routed async, not
 * handled inline); the Messenger worker drain runs the handler, writing an internal
 * escalation comment. low/normal tickets are left alone. Proves the
 * enqueue→route→transport→drain→handler round-trip in one process (the in-memory
 * transport's scope; cross-process outbox is out of scope this cycle).
 *
 * @internal
 */
#[CoversNothing]
final class EscalationTest extends DemoTestCase
{
    #[Test]
    public function urgentTicketEnqueuesSlaEscalationThenDrainWritesInternalComment(): void
    {
        self::assertSame(0, $this->queued());

        $envelope = $this->bus()->dispatch(new CreateTicketCommand(
            subject: 'Production outage',
            priority: 'urgent',
            customerId: 1,
        ));
        $ticketId = (int) $envelope->last(HandledStamp::class)?->getResult();
        self::assertGreaterThan(0, $ticketId);

        // Routed async by the SendersLocator — queued, not handled inline.
        self::assertSame(1, $this->queuedOf(EscalateSlaCommand::class), 'escalation queued, not handled inline');
        self::assertSame(0, $this->escalationCount($ticketId), 'no escalation comment before drain');

        $this->drain();
        self::assertSame(0, $this->queued());
        self::assertSame(1, $this->escalationCount($ticketId), 'escalation comment written on drain');
    }

    #[Test]
    public function anEscalationSentWhileAUserActsCarriesThatUser(): void
    {
        $response = $this->handle('POST', '/api/tickets', ['subject' => 'Production outage', 'customer_id' => '1', 'priority' => 'urgent', 'channel' => 'web'], ['HTTP_ACCEPT' => 'application/json']);
        self::assertSame(201, $response->getStatusCode(), (string) $response->getContent());

        $agent = $this->signedInId();
        self::assertNotNull($agent);
        self::assertSame([$agent], $this->queuedUsers(), 'the bus stamps who opened the ticket on the escalation it sends');
    }

    #[Test]
    public function theSweepSendsItsEscalationsWithNoUser(): void
    {
        $ticket = new Ticket(['subject' => 'Late urgent', 'status' => 'open', 'priority' => 'urgent', 'channel' => 'web', 'customer_id' => 1, 'due_at' => time() - 60, 'created_at' => time()]);
        $ticket->save();

        // setUp() signed the agent in, so the session holds a user; the sweep
        // still runs as system work: a scheduler or cron run, outside any request.
        self::assertNotNull($this->signedInId(), 'the session holds a user');
        $this->bus()->dispatch(new SweepSlaCommand());

        self::assertSame([null], $this->queuedUsers(), 'system work stamps no user, even while the session holds one');
    }

    #[Test]
    public function normalTicketDoesNotEscalate(): void
    {
        $envelope = $this->bus()->dispatch(new CreateTicketCommand(
            subject: 'Minor typo',
            priority: 'normal',
            customerId: 1,
        ));
        $ticketId = (int) $envelope->last(HandledStamp::class)?->getResult();

        self::assertSame(0, $this->queuedOf(EscalateSlaCommand::class), 'normal priority enqueues no escalation');
        self::assertSame(0, $this->escalationCount($ticketId));
    }

    #[Test]
    public function twoSweepsEscalateABreachedTicketOnce(): void
    {
        $ticketId = $this->breachedTicket();

        $this->bus()->dispatch(new SweepSlaCommand());
        $this->drain();
        $this->bus()->dispatch(new SweepSlaCommand());
        $this->drain();

        self::assertSame(1, $this->escalationCount($ticketId), 'the second sweep skips the escalated ticket');
    }

    #[Test]
    public function aTicketEscalatedOnCreationIsStillEscalatedOnceWhenItsSlaBreaches(): void
    {
        $envelope = $this->bus()->dispatch(new CreateTicketCommand(
            subject: 'Checkout down',
            priority: 'urgent',
            customerId: 1,
        ));
        $ticketId = (int) $envelope->last(HandledStamp::class)?->getResult();
        $this->drain();
        self::assertSame(1, $this->escalationCount($ticketId), 'the creation hook escalated the ticket');
        self::assertNotNull(Ticket::find($ticketId)?->escalated_at);

        $this->service(ConnectionAdapterInterface::class)
            ->execute('UPDATE tickets SET status = ?, due_at = ? WHERE id = ?', ['open', time() - 60, $ticketId]);

        $this->bus()->dispatch(new SweepSlaCommand());
        $this->drain();
        self::assertSame(1, $this->breachCount($ticketId), 'the sweep escalates the breach despite the creation mark');

        $this->bus()->dispatch(new SweepSlaCommand());
        $this->drain();
        self::assertSame(1, $this->breachCount($ticketId), 'the second sweep skips the ticket marked for the breach');
        self::assertSame(2, $this->escalationCount($ticketId));
    }

    #[Test]
    public function aTicketTheGuardRefusesThrowsAndLeavesNoComment(): void
    {
        $ticketId = $this->breachedTicket();
        // A row an older release wrote with a priority outside the closed list.
        $this->service(ConnectionAdapterInterface::class)
            ->execute('UPDATE tickets SET priority = ? WHERE id = ?', ['critical', $ticketId]);

        try {
            $this->service(EscalateSlaCommandHandler::class)(new EscalateSlaCommand($ticketId, 'critical', EscalateSlaCommand::REASON_BREACH));
            self::fail('a refused save throws');
        } catch (UnrecoverableMessageHandlingException $unrecoverableMessageHandlingException) {
            self::assertInstanceOf(TicketNotSavedException::class, $unrecoverableMessageHandlingException->getPrevious());
        }

        self::assertSame(0, $this->escalationCount($ticketId), 'the comment is rolled back');
        self::assertNull(Ticket::find($ticketId)?->sla_breached_at);
    }

    #[Test]
    public function aRefusedCommentRollsTheClaimBack(): void
    {
        $ticketId = $this->breachedTicket();
        Comment::saving(static fn (): bool => false);

        try {
            $this->service(EscalateSlaCommandHandler::class)(new EscalateSlaCommand($ticketId, 'urgent', EscalateSlaCommand::REASON_BREACH));
            self::fail('a refused comment throws');
        } catch (UnrecoverableMessageHandlingException $unrecoverableMessageHandlingException) {
            self::assertInstanceOf(TicketNotSavedException::class, $unrecoverableMessageHandlingException->getPrevious());
        } finally {
            Comment::flushEventListeners();
        }

        self::assertSame(0, $this->escalationCount($ticketId), 'no comment is stored');
        self::assertNull(Ticket::find($ticketId)?->sla_breached_at, 'the claim is rolled back');
    }

    #[Test]
    public function aRetriedEscalationWritesOneComment(): void
    {
        $ticketId = $this->breachedTicket();
        $failures = 1;
        $this->service(HookManagerInterface::class)->addAction('demo.ticket.escalated', static function () use (&$failures): void {
            if ($failures-- > 0) {
                throw new RuntimeException('listener down');
            }
        });
        $handler = $this->service(EscalateSlaCommandHandler::class);
        $command = new EscalateSlaCommand($ticketId, 'urgent');

        try {
            $handler($command);
            self::fail('the first attempt fails in the hook');
        } catch (RuntimeException) {
        }
        self::assertSame(0, $this->escalationCount($ticketId), 'a failed attempt leaves no comment');

        self::assertGreaterThan(0, $handler($command));
        self::assertSame(1, $this->escalationCount($ticketId), 'the retry writes one comment');
    }

    #[Test]
    public function aWriteBetweenTheReadAndTheTransactionIsKept(): void
    {
        $ticketId = $this->breachedTicket();
        $handler = $this->handlerWithAWriteBeforeTheTransaction('UPDATE tickets SET status = ? WHERE id = ?', ['resolved', $ticketId]);

        self::assertGreaterThan(0, $handler(new EscalateSlaCommand($ticketId, 'urgent', EscalateSlaCommand::REASON_BREACH)));

        $ticket = Ticket::find($ticketId);
        self::assertSame('resolved', $ticket?->status, 'the status an agent set in between is kept');
        self::assertNotNull($ticket?->sla_breached_at);
    }

    #[Test]
    public function aMarkSetBetweenTheReadAndTheTransactionSkipsTheEscalation(): void
    {
        $ticketId = $this->breachedTicket();
        $handler = $this->handlerWithAWriteBeforeTheTransaction('UPDATE tickets SET sla_breached_at = ? WHERE id = ?', [123, $ticketId]);

        self::assertSame(0, $handler(new EscalateSlaCommand($ticketId, 'urgent', EscalateSlaCommand::REASON_BREACH)));

        self::assertSame(0, $this->escalationCount($ticketId), 'the mark read inside the transaction stops a second comment');
        self::assertSame(123, (int) Ticket::find($ticketId)?->sla_breached_at, 'the mark of the other worker is kept');
    }

    #[Test]
    public function twoWorkersHandlingTheSameEscalationWriteItOnce(): void
    {
        $ticketId = $this->breachedTicket();
        $command = new EscalateSlaCommand($ticketId, 'urgent', EscalateSlaCommand::REASON_BREACH);
        $first = $this->service(EscalateSlaCommandHandler::class);
        $firstResult = null;
        // The second worker has read the unmarked row; the first worker then
        // escalates the ticket before the second one claims the mark.
        $second = $this->handlerWithWorkBeforeTheTransaction(static function () use ($first, $command, &$firstResult): void {
            $firstResult = $first($command);
        });

        self::assertSame(0, $second($command), 'the second claim changes no row');
        self::assertGreaterThan(0, $firstResult);
        self::assertSame(1, $this->breachCount($ticketId), 'one comment for the two workers');
    }

    #[Test]
    public function aTicketTheGuardRefusesGoesToTheFailureTransport(): void
    {
        $ticketId = $this->breachedTicket();
        $this->service(ConnectionAdapterInterface::class)
            ->execute('UPDATE tickets SET priority = ? WHERE id = ?', ['critical', $ticketId]);

        $this->expectException(UnrecoverableMessageHandlingException::class);

        $this->service(EscalateSlaCommandHandler::class)(new EscalateSlaCommand($ticketId, 'critical', EscalateSlaCommand::REASON_BREACH));
    }

    /**
     * A handler whose transaction first runs $sql on the real connection, as
     * another writer would between the handler's first read and its
     * transaction.
     *
     * @param list<mixed> $params
     */
    private function handlerWithAWriteBeforeTheTransaction(string $sql, array $params): EscalateSlaCommandHandler
    {
        $real = $this->service(ConnectionAdapterInterface::class);

        return $this->handlerWithWorkBeforeTheTransaction(static function () use ($real, $sql, $params): void {
            $real->execute($sql, $params);
        });
    }

    /**
     * A handler whose transaction first runs $before, as another worker would
     * between the handler's first read and its transaction.
     *
     * @param callable(): void $before
     */
    private function handlerWithWorkBeforeTheTransaction(callable $before): EscalateSlaCommandHandler
    {
        $real = $this->service(ConnectionAdapterInterface::class);
        $connection = $this->createMock(ConnectionAdapterInterface::class);
        $connection->method('transaction')->willReturnCallback(static function (callable $work) use ($real, $before): mixed {
            $before();

            return $real->transaction($work);
        });
        $connection->method('execute')->willReturnCallback(static fn (string $sql, array $params = []): int => $real->execute($sql, $params));
        $connection->method('fetch')->willReturnCallback(static fn (string $sql, array $params = []): ?array => $real->fetch($sql, $params));
        $connection->method('fetchAll')->willReturnCallback(static fn (string $sql, array $params = []): array => $real->fetchAll($sql, $params));
        $connection->method('dialect')->willReturnCallback(static fn (): SqlDialectInterface => $real->dialect());
        $connection->method('supports')->willReturnCallback(static fn (Capability $feature): bool => $real->supports($feature));

        return new EscalateSlaCommandHandler(
            $this->service(LoggerInterface::class),
            $this->service(HookManagerInterface::class),
            new TicketRepository($connection),
            $this->service(CommentRepository::class),
        );
    }

    private function breachedTicket(): int
    {
        $ticket = new Ticket([
            'subject' => 'Breached SLA',
            'status' => 'open',
            'priority' => 'urgent',
            'channel' => 'web',
            'customer_id' => 1,
            'due_at' => time() - 3600,
            'created_at' => time() - 7200,
        ]);
        $ticket->save();

        return (int) $ticket->getKey();
    }

    /**
     * The user each queued envelope was stamped with, read back from the
     * transport as a worker reads it.
     *
     * @return list<null|int|string>
     */
    private function queuedUsers(): array
    {
        $receiver = $this->service('messenger.transport.async');
        \assert($receiver instanceof ReceiverInterface);

        $users = [];
        foreach ($receiver->get() as $envelope) {
            $stamp = $envelope->last(UserContextStamp::class);
            self::assertInstanceOf(UserContextStamp::class, $stamp, 'every sent envelope carries a user context stamp');
            $users[] = $stamp->getUserId();
        }

        return $users;
    }

    private function bus(): MessageBusInterface
    {
        return $this->service(MessageBusInterface::class);
    }

    private function escalationCount(int $ticketId): int
    {
        $row = $this->service(ConnectionAdapterInterface::class)
            ->fetch("SELECT COUNT(*) AS n FROM comments WHERE ticket_id = ? AND author = 'SLA monitor'", [$ticketId]);

        return (int) ($row['n'] ?? 0);
    }

    private function breachCount(int $ticketId): int
    {
        $row = $this->service(ConnectionAdapterInterface::class)
            ->fetch("SELECT COUNT(*) AS n FROM comments WHERE ticket_id = ? AND author = 'SLA monitor' AND body LIKE 'SLA breach:%'", [$ticketId]);

        return (int) ($row['n'] ?? 0);
    }
}
