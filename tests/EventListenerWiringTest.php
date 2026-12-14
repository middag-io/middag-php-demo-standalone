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
use Middag\Demo\Helpdesk\Command\MailNewTicketCommand;
use Middag\Demo\Helpdesk\Event\TicketCreated;
use Middag\Demo\Helpdesk\Persistence\Model\Ticket;
use Middag\Demo\Helpdesk\Tests\Support\DemoTestCase;
use Middag\Demo\Helpdesk\Tests\Support\Mail\MailSpyModule;
use Middag\Demo\Helpdesk\Tests\Support\Mail\SpyMailer;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * The domain event reaches its #[AsEventListener] through the composition's
 * Symfony event dispatcher, both when the create handler dispatches it and
 * when a caller dispatches it directly. The listener sends the mail command to
 * the async transport, so nothing is mailed inside the request; the worker
 * mails the help desk when it drains the transport, and the test-only
 * SpyMailer records the mail.
 *
 * @internal
 */
#[CoversNothing]
final class EventListenerWiringTest extends DemoTestCase
{
    #[Test]
    public function aDispatchedEventReachesTheListener(): void
    {
        $ticket = new Ticket(['subject' => 'Printer jam', 'priority' => 'low', 'channel' => 'web', 'customer_id' => 1, 'created_at' => time()]);
        $ticket->save();

        $id = (int) $ticket->getKey();
        $event = new TicketCreated($id, 'low');

        self::assertSame($event, $this->service(EventDispatcherInterface::class)->dispatch($event));
        self::assertSame(1, $this->queuedOf(MailNewTicketCommand::class), 'the mail is queued');
        self::assertSame([], $this->mailer()->subjects, 'nothing is mailed before the worker runs');

        $this->drain();
        self::assertSame(['New ticket #' . $id . ': Printer jam'], $this->mailer()->subjects);
    }

    #[Test]
    public function creatingATicketDispatchesTheEvent(): void
    {
        $envelope = $this->service(MessageBusInterface::class)->dispatch(new CreateTicketCommand(subject: 'Printer jam', priority: 'low', customerId: 1));
        $id = (int) $envelope->last(HandledStamp::class)?->getResult();

        self::assertGreaterThan(0, $id);
        self::assertSame(1, $this->queuedOf(MailNewTicketCommand::class), 'the mail is queued');
        self::assertSame([], $this->mailer()->subjects, 'nothing is mailed before the worker runs');

        $this->drain();
        self::assertSame(['New ticket #' . $id . ': Printer jam'], $this->mailer()->subjects);
    }

    protected function extraModules(): array
    {
        return [MailSpyModule::class];
    }

    private function mailer(): SpyMailer
    {
        $mailer = $this->service(SpyMailer::class);
        self::assertInstanceOf(SpyMailer::class, $mailer);

        return $mailer;
    }
}
