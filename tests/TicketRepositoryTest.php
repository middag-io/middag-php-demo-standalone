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

use InvalidArgumentException;
use LogicException;
use Middag\Demo\Helpdesk\Entity\Ticket;
use Middag\Demo\Helpdesk\Persistence\Repository\TicketRepository;
use Middag\Demo\Helpdesk\Tests\Support\DemoTestCase;
use Middag\Framework\Database\Contract\ConnectionAdapterInterface;
use Middag\Framework\Exception\MiddagNotFoundException;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;

/**
 * TicketRepository: writes run through the model, so its saving guard refuses
 * a status or priority outside the closed lists; the escalation mark is
 * claimed once, on a closed list of columns.
 *
 * @internal
 */
#[CoversNothing]
final class TicketRepositoryTest extends DemoTestCase
{
    #[Test]
    public function theSavingGuardRefusesAnInvalidInsertThroughTheRepository(): void
    {
        $before = $this->ticketCount();

        self::assertNull($this->tickets()->store(new Ticket(id: null, subject: 'Bad priority', priority: 'critical', customerId: 1)));
        self::assertNull($this->tickets()->store(new Ticket(id: null, subject: 'Bad status', status: 'archived', customerId: 1)));
        self::assertSame($before, $this->ticketCount(), 'no row');

        $this->expectException(LogicException::class);
        $this->tickets()->save(new Ticket(id: null, subject: 'Bad priority', priority: 'critical', customerId: 1));
    }

    #[Test]
    public function theSavingGuardRefusesAnInvalidUpdateThroughTheRepository(): void
    {
        $id = $this->tickets()->store(new Ticket(id: null, subject: 'Fine', customerId: 1, createdAt: time()));
        self::assertIsInt($id);

        $ticket = $this->tickets()->get($id);
        $ticket->status = 'archived';
        self::assertNull($this->tickets()->store($ticket));
        self::assertSame('new', $this->tickets()->get($id)->status, 'the row is unchanged');

        $ticket->status = 'open';
        self::assertSame($id, $this->tickets()->store($ticket));
        self::assertSame('open', $this->tickets()->get($id)->status);
    }

    #[Test]
    public function getThrowsNotFoundForAMissingTicket(): void
    {
        $this->expectException(MiddagNotFoundException::class);
        $this->tickets()->get(999_999);
    }

    #[Test]
    public function claimMarkSetsTheMarkOnce(): void
    {
        $id = (int) $this->tickets()->store(new Ticket(id: null, subject: 'Escalate me', priority: 'urgent', customerId: 1, createdAt: time()));

        self::assertSame(1, $this->tickets()->claimMark($id, 'escalated_at', 1_000));
        self::assertSame(0, $this->tickets()->claimMark($id, 'escalated_at', 2_000), 'a second claim changes nothing');
        self::assertSame(1_000, $this->tickets()->get($id)->escalatedAt);
        self::assertNull($this->tickets()->get($id)->slaBreachedAt, 'the other mark is untouched');
        self::assertSame(0, $this->tickets()->claimMark(999_999, 'sla_breached_at', 1_000), 'a missing ticket');
    }

    #[Test]
    public function storeRefusesAChangedMarkInsteadOfDroppingIt(): void
    {
        $id = (int) $this->tickets()->store(new Ticket(id: null, subject: 'Mark me', customerId: 1, createdAt: time()));
        $stored = $this->tickets()->get($id);

        self::assertSame($id, $this->tickets()->store($stored), 'an unchanged mark passes');

        $forged = new Ticket(id: $id, subject: $stored->subject, customerId: 1, escalatedAt: 1_000, createdAt: $stored->createdAt);

        try {
            $this->tickets()->store($forged);
            self::fail('store() must refuse a mark it cannot write');
        } catch (LogicException $logicException) {
            self::assertStringContainsString('cannot write "escalated_at"', $logicException->getMessage());
        }

        self::assertNull($this->tickets()->get($id)->escalatedAt, 'the row is unchanged');

        $this->expectException(LogicException::class);
        $this->tickets()->store(new Ticket(id: null, subject: 'New and breached', customerId: 1, slaBreachedAt: 1_000));
    }

    #[Test]
    public function storeKeepsAMarkClaimedBetweenGetAndStore(): void
    {
        $id = (int) $this->tickets()->store(new Ticket(id: null, subject: 'Race me', priority: 'urgent', customerId: 1, createdAt: time()));
        $read = $this->tickets()->get($id);
        self::assertNull($read->escalatedAt);

        // The escalation worker and the SLA sweep commit their marks after the read.
        self::assertSame(1, $this->tickets()->claimMark($id, 'escalated_at', 1_000));
        self::assertSame(1, $this->tickets()->claimMark($id, 'sla_breached_at', 2_000));

        $read->status = 'open';
        self::assertSame($id, $this->tickets()->store($read), 'a stale null is not a write');

        $after = $this->tickets()->get($id);
        self::assertSame('open', $after->status);
        self::assertSame(1_000, $after->escalatedAt, 'the claimed mark is kept');
        self::assertSame(2_000, $after->slaBreachedAt, 'the claimed mark is kept');

        $forged = $this->tickets()->get($id);
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('cannot write "escalated_at"');
        $this->tickets()->store(new Ticket(id: $id, subject: $forged->subject, status: $forged->status, priority: $forged->priority, customerId: 1, escalatedAt: 3_000, slaBreachedAt: 2_000, createdAt: $forged->createdAt));
    }

    #[Test]
    public function claimMarkRefusesAColumnOutsideTheClosedList(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown escalation mark column "status".');

        $this->tickets()->claimMark(1, 'status', time());
    }

    private function tickets(): TicketRepository
    {
        return new TicketRepository($this->service(ConnectionAdapterInterface::class));
    }

    private function ticketCount(): int
    {
        $row = $this->service(ConnectionAdapterInterface::class)->fetch('SELECT COUNT(*) AS n FROM helpdesk_tickets');

        return (int) ($row['n'] ?? 0);
    }
}
