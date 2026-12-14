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

use Middag\Demo\Helpdesk\Command\MailNewTicketCommandHandler;
use Middag\Demo\Helpdesk\Event\TicketCreated;
use Middag\Demo\Helpdesk\Notification\MailOnTicketCreated;
use Middag\Demo\Helpdesk\Notification\TicketCreatedNotifier;
use Middag\Demo\Helpdesk\Persistence\Model\Ticket;
use Middag\Demo\Helpdesk\Tests\Support\DemoTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;
use Symfony\Component\VarExporter\LazyObjectInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Symfony's `#[Lazy]` on the new-ticket mail notifier: the handler that holds
 * it gets a lazy object, and the notifier (with its mailer and attachment
 * store) is built only when the worker mails the first ticket, never by the
 * request that creates it.
 *
 * @internal
 */
#[CoversNothing]
final class LazyServiceTest extends DemoTestCase
{
    #[Test]
    public function theNotifierIsNotBuiltUntilAMailIsSent(): void
    {
        $this->service(MailOnTicketCreated::class);
        $this->service(MailNewTicketCommandHandler::class);
        $notifier = $this->service(TicketCreatedNotifier::class);
        self::assertFalse($this->initialized($notifier), 'creating the listener and the handler does not build the notifier');

        $ticket = new Ticket(['subject' => 'Lazy check', 'priority' => 'low', 'channel' => 'web', 'customer_id' => 1, 'created_at' => time()]);
        $ticket->save();
        $this->service(EventDispatcherInterface::class)->dispatch(new TicketCreated((int) $ticket->getKey(), 'low'));
        self::assertFalse($this->initialized($notifier), 'the event only queues the mail');

        $this->drain();
        self::assertTrue($this->initialized($notifier), 'the first mail builds the notifier');
    }

    private function initialized(object $service): bool
    {
        if (\PHP_VERSION_ID >= 80400) {
            $reflection = new ReflectionClass($service);
            if ($reflection->isUninitializedLazyObject($service)) {
                return false;
            }
        }

        return !$service instanceof LazyObjectInterface || $service->isLazyObjectInitialized();
    }
}
