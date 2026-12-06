<?php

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
use Middag\Demo\Helpdesk\Tests\Support\DemoTestCase;
use Middag\Framework\Database\Contract\ConnectionAdapterInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;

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
        self::assertSame(1, $this->queued(), 'escalation queued, not handled inline');
        self::assertSame(0, $this->escalationCount($ticketId), 'no escalation comment before drain');

        $this->drain();
        self::assertSame(0, $this->queued());
        self::assertSame(1, $this->escalationCount($ticketId), 'escalation comment written on drain');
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

        self::assertSame(0, $this->queued(), 'normal priority enqueues no escalation');
        self::assertSame(0, $this->escalationCount($ticketId));
    }

    private function bus(): MessageBusInterface
    {
        return $this->service(MessageBusInterface::class);
    }

    private function escalationCount(int $ticketId): int
    {
        $row = $this->service(ConnectionAdapterInterface::class)
            ->fetch("SELECT COUNT(*) AS n FROM helpdesk_comments WHERE ticket_id = ? AND author = 'SLA monitor'", [$ticketId]);

        return (int) ($row['n'] ?? 0);
    }
}
