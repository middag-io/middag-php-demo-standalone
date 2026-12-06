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
