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
use Middag\Demo\Helpdesk\Persistence\Model\Ticket;
use Middag\Demo\Helpdesk\Schedule\RemindStaleTicketsCommand;
use Middag\Demo\Helpdesk\Schedule\RemindStaleTicketsCommandHandler;
use Middag\Demo\Helpdesk\Schedule\SweepSlaCommand;
use Middag\Demo\Helpdesk\Tests\Support\DemoTestCase;
use Middag\Framework\Bus\Attribute\RecurringCommand;
use Middag\Framework\Bus\Command\CommandSerializer;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;

/**
 * The converged Symfony Messenger bus of the composition: handlers declared
 * with `#[AsMessageHandler]`, synchronous by default, asynchronous when the
 * message carries `#[AsMessage(transport:)]`, drained by `messenger:consume`.
 *
 * @internal
 */
#[CoversNothing]
final class BusTest extends DemoTestCase
{
    #[Test]
    public function syncDispatchPersistsTicketAndReturnsIdViaHandledStamp(): void
    {
        $envelope = $this->bus()->dispatch(new CreateTicketCommand(subject: 'Buy milk', priority: 'high', customerId: 1));
        $id = $envelope->last(HandledStamp::class)?->getResult();

        self::assertIsInt($id);
        self::assertGreaterThan(0, $id);

        $ticket = Ticket::find($id);
        self::assertInstanceOf(Ticket::class, $ticket);
        self::assertSame('Buy milk', $ticket->subject);
        self::assertSame('high', $ticket->priority);
    }

    #[Test]
    public function directAsyncDispatchIsQueuedNotHandledInline(): void
    {
        // A `normal` ticket does not auto-escalate, so the transport starts empty.
        $envelope = $this->bus()->dispatch(new CreateTicketCommand(subject: 'Quiet', priority: 'normal', customerId: 1));
        $ticketId = (int) $envelope->last(HandledStamp::class)?->getResult();
        self::assertSame(0, $this->queuedOf(EscalateSlaCommand::class), 'normal ticket does not enqueue an escalation');

        // #[AsMessage(transport: 'async')] routes it to the durable transport.
        $sent = $this->bus()->dispatch(new EscalateSlaCommand($ticketId, 'high'));
        self::assertNull($sent->last(HandledStamp::class), 'queued, not handled inline');
        self::assertSame(1, $this->queuedOf(EscalateSlaCommand::class));

        $this->drain();
        self::assertSame(0, $this->queued());
    }

    #[Test]
    public function commandSerializerRoundTripsViaPayload(): void
    {
        $serializer = new CommandSerializer();

        $encoded = $serializer->encode(new Envelope(new CreateTicketCommand(subject: 'Hello', body: 'note', priority: 'high', customerId: 1)));

        $decoded = $serializer->decode($encoded)->getMessage();
        self::assertInstanceOf(CreateTicketCommand::class, $decoded);
        self::assertSame('Hello', $decoded->subject);
        self::assertSame('high', $decoded->priority);
        self::assertSame(1, $decoded->customerId);
    }

    #[Test]
    public function theSlaSweepIsARecurringCommandEveryFiveMinutes(): void
    {
        $attributes = (new ReflectionClass(SweepSlaCommand::class))->getAttributes(RecurringCommand::class);
        self::assertCount(1, $attributes);
        self::assertSame('*/5 * * * *', $attributes[0]->newInstance()->cron);

        [$code, $output] = $this->console('debug:scheduler');
        self::assertSame(0, $code, $output);
        self::assertStringContainsString('*/5 * * * *', $output, 'the scheduler lists the recurring SLA sweep');
    }

    #[Test]
    public function theSchedulerListsBothRecurringCommands(): void
    {
        $attributes = (new ReflectionClass(RemindStaleTicketsCommand::class))->getAttributes(RecurringCommand::class);
        self::assertCount(1, $attributes);
        self::assertSame('1 day', $attributes[0]->newInstance()->every);

        [$code, $output] = $this->console('debug:scheduler');
        self::assertSame(0, $code, $output);
        self::assertStringContainsString('*/5 * * * *', $output);
        self::assertStringContainsString('every 1 day', $output, 'the scheduler lists the daily stale reminder');
    }

    #[Test]
    public function theStaleReminderFindsOnlyLongPendingTickets(): void
    {
        $old = time() - RemindStaleTicketsCommandHandler::STALE_AFTER - 60;
        $stale = $this->pendingTicket('Waiting on customer', $old);
        $this->pendingTicket('Just parked', time());
        $open = new Ticket(['subject' => 'Old but open', 'status' => 'open', 'priority' => 'normal', 'channel' => 'web', 'customer_id' => 1, 'created_at' => $old]);
        $open->save();

        $ids = $this->bus()->dispatch(new RemindStaleTicketsCommand())->last(HandledStamp::class)?->getResult();

        self::assertSame([$stale], $ids);
    }

    #[Test]
    public function theSweepEscalatesOnlyOpenHighOrUrgentTicketsPastTheirDueTime(): void
    {
        $due = $this->ticket('Late urgent', 'urgent', time() - 60);
        $this->ticket('Late normal', 'normal', time() - 60);
        $this->ticket('Urgent, not due', 'urgent', time() + 3600);
        $this->drain();

        $count = $this->bus()->dispatch(new SweepSlaCommand())->last(HandledStamp::class)?->getResult();

        self::assertSame(1, $count);
        self::assertSame(1, $this->queued());
        $this->drain();
        self::assertSame(0, $this->queued());
        self::assertGreaterThan(0, $due);
    }

    /**
     * A ticket written straight to the table: the create command would queue
     * its own escalation, and an escalated ticket is out of the sweep.
     */
    private function ticket(string $subject, string $priority, int $dueAt): int
    {
        $ticket = new Ticket(['subject' => $subject, 'status' => 'open', 'priority' => $priority, 'channel' => 'web', 'customer_id' => 1, 'due_at' => $dueAt, 'created_at' => time()]);
        $ticket->save();

        return (int) $ticket->getKey();
    }

    private function bus(): MessageBusInterface
    {
        return $this->service(MessageBusInterface::class);
    }

    private function pendingTicket(string $subject, int $createdAt): int
    {
        $ticket = new Ticket(['subject' => $subject, 'status' => 'pending', 'priority' => 'normal', 'channel' => 'web', 'customer_id' => 1, 'created_at' => $createdAt]);
        $ticket->save();

        return (int) $ticket->getKey();
    }
}
