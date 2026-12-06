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
use Middag\Demo\Helpdesk\Event\TicketCreated;
use Middag\Demo\Helpdesk\Notification\MailOnTicketCreated;
use Middag\Demo\Helpdesk\Tests\Support\DemoTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * The domain event reaches its #[AsEventListener] through the composition's
 * Symfony event dispatcher, both when the create handler dispatches it and
 * when a caller dispatches it directly.
 *
 * @internal
 */
#[CoversNothing]
final class EventListenerWiringTest extends DemoTestCase
{
    #[Test]
    public function aDispatchedEventReachesTheListener(): void
    {
        $event = new TicketCreated(77, 'low');

        self::assertSame($event, $this->service(EventDispatcherInterface::class)->dispatch($event));
        self::assertContains(77, $this->service(MailOnTicketCreated::class)->notified());
    }

    #[Test]
    public function creatingATicketDispatchesTheEvent(): void
    {
        $envelope = $this->service(MessageBusInterface::class)->dispatch(new CreateTicketCommand(subject: 'Printer jam', priority: 'low', customerId: 1));
        $id = (int) $envelope->last(HandledStamp::class)?->getResult();

        self::assertGreaterThan(0, $id);
        self::assertSame([$id], $this->service(MailOnTicketCreated::class)->notified());
    }
}
