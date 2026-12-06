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

use Middag\Demo\Helpdesk\Command\EscalateSlaCommand;
use Middag\Demo\Helpdesk\Persistence\Model\Ticket;
use Middag\Demo\Helpdesk\Tests\Support\DemoTestCase;
use Middag\Framework\Kernel\Contract\HookManagerInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Retry\RetryStrategyInterface;
use Symfony\Component\Messenger\Stamp\RedeliveryStamp;
use Symfony\Component\Messenger\Transport\Receiver\ListableReceiverInterface;

/**
 * The domain's own unrecoverable path: an SLA escalation for a ticket that no
 * longer exists skips the retries and lands in the failure transport, where
 * `messenger:failed:show` lists it. A recoverable failure goes through the
 * retry strategy of the transport (three retries) before it lands there.
 *
 * @internal
 */
#[CoversNothing]
final class MessengerFailureTransportTest extends DemoTestCase
{
    #[Test]
    public function escalatingAMissingTicketLandsInTheFailureTransport(): void
    {
        $this->service(MessageBusInterface::class)->dispatch(new EscalateSlaCommand(999999, 'urgent'));
        self::assertSame(1, $this->queued());

        $this->drain();

        self::assertSame(0, $this->queued(), 'no retry is scheduled for an unrecoverable failure');
        self::assertSame(1, $this->queued('failed'));

        [$code, $output] = $this->console('messenger:failed:show');
        self::assertSame(0, $code, $output);
        self::assertStringContainsString(EscalateSlaCommand::class, $output);
    }

    #[Test]
    public function aRecoverableFailureIsRetriedThreeTimesThenLandsInTheFailureTransport(): void
    {
        $ticket = new Ticket(['subject' => 'Retry me', 'status' => 'open', 'priority' => 'urgent', 'channel' => 'web', 'customer_id' => 1, 'created_at' => time()]);
        $ticket->save();

        $attempts = 0;
        $this->service(HookManagerInterface::class)->addAction('demo.ticket.escalated', static function () use (&$attempts): never {
            ++$attempts;

            throw new RuntimeException('listener down');
        });

        $this->service(MessageBusInterface::class)->dispatch(new EscalateSlaCommand((int) $ticket->getKey(), 'urgent'));

        // The retries wait out the strategy's delays (1 s, 2 s, 4 s).
        for ($round = 0; $round < 15 && 0 === $this->queued('failed'); ++$round) {
            $this->drain();
        }

        self::assertSame(4, $attempts, 'the first attempt and three retries');
        self::assertSame(0, $this->queued(), 'no retry is left on the async transport');
        self::assertSame(1, $this->queued('failed'));

        $failed = $this->service('messenger.transport.failed');
        self::assertInstanceOf(ListableReceiverInterface::class, $failed);
        $envelopes = iterator_to_array($failed->all(), false);
        self::assertCount(1, $envelopes);
        $envelope = $envelopes[0];
        self::assertInstanceOf(Envelope::class, $envelope);
        $counts = array_map(static fn (RedeliveryStamp $stamp): int => $stamp->getRetryCount(), $envelope->all(RedeliveryStamp::class));
        // Each retry stamps its count; the failure transport appends a reset (0).
        self::assertSame([1, 2, 3, 0], $counts, 'the envelope carries three redeliveries');
    }

    #[Test]
    public function theAsyncTransportHasSymfonysRetryStrategy(): void
    {
        $strategy = $this->service('messenger.retry.multiplier_retry_strategy.async');

        self::assertInstanceOf(RetryStrategyInterface::class, $strategy);
    }
}
