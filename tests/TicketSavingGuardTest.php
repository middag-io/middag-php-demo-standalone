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
use Middag\Demo\Helpdesk\Command\TicketNotSavedException;
use Middag\Demo\Helpdesk\Command\TransitionTicketCommand;
use Middag\Demo\Helpdesk\Command\UpdateTicketCommand;
use Middag\Demo\Helpdesk\Event\TicketCreated;
use Middag\Demo\Helpdesk\Tests\Support\DemoTestCase;
use Middag\Framework\Database\Contract\ConnectionAdapterInterface;
use Middag\Framework\Kernel\Contract\HookManagerInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;

/**
 * A write the cancelable `saving` guard of Ticket refuses fails loudly in the
 * command handlers: no row, no tag, no hook and no event.
 *
 * @internal
 */
#[CoversNothing]
final class TicketSavingGuardTest extends DemoTestCase
{
    #[Test]
    public function aRefusedCreateHasNoSideEffect(): void
    {
        $events = 0;
        $this->service(EventDispatcherInterface::class)->addListener(TicketCreated::class, static function () use (&$events): void {
            ++$events;
        });
        $tickets = $this->rows('helpdesk_tickets');
        $tags = $this->rows('helpdesk_tags');

        $this->assertRefused(fn (): Envelope => $this->bus()->dispatch(new CreateTicketCommand(subject: 'Bad priority', priority: 'critical', customerId: 1, tags: 'orphan-tag')));

        self::assertSame($tickets, $this->rows('helpdesk_tickets'), 'no row');
        self::assertSame($tags, $this->rows('helpdesk_tags'), 'no tag');
        self::assertSame(0, $this->hooks()->didAction('demo.ticket.created'), 'no hook');
        self::assertSame(0, $events, 'no event');
        self::assertSame(0, $this->queued(), 'no escalation queued');
    }

    #[Test]
    public function aRefusedUpdateOrTransitionHasNoSideEffect(): void
    {
        $id = (int) $this->bus()->dispatch(new CreateTicketCommand(subject: 'Fine', priority: 'normal', customerId: 1))->last(HandledStamp::class)?->getResult();
        $tags = $this->rows('helpdesk_tags');

        $this->assertRefused(fn (): Envelope => $this->bus()->dispatch(new UpdateTicketCommand(id: $id, subject: 'Fine', priority: 'critical', tags: 'orphan-tag')));
        $this->assertRefused(fn (): Envelope => $this->bus()->dispatch(new TransitionTicketCommand(id: $id, toStatus: 'archived')));

        self::assertSame($tags, $this->rows('helpdesk_tags'), 'no tag');
        self::assertSame(0, $this->hooks()->didAction('demo.ticket.updated'));
        self::assertSame(0, $this->hooks()->didAction('demo.ticket.transitioned'));
        $row = $this->service(ConnectionAdapterInterface::class)->fetch('SELECT priority, status FROM helpdesk_tickets WHERE id = ?', [$id]);
        self::assertSame(['priority' => 'normal', 'status' => 'new'], $row);
    }

    /**
     * @param callable(): mixed $dispatch
     */
    private function assertRefused(callable $dispatch): void
    {
        try {
            $dispatch();
            self::fail('the refused write throws');
        } catch (HandlerFailedException $handlerFailedException) {
            self::assertInstanceOf(TicketNotSavedException::class, $handlerFailedException->getPrevious());
        }
    }

    private function rows(string $table): int
    {
        $row = $this->service(ConnectionAdapterInterface::class)->fetch(sprintf('SELECT COUNT(*) AS n FROM %s', $table));

        return (int) ($row['n'] ?? 0);
    }

    private function hooks(): HookManagerInterface
    {
        return $this->service(HookManagerInterface::class);
    }

    private function bus(): MessageBusInterface
    {
        return $this->service(MessageBusInterface::class);
    }
}
