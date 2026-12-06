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

use Middag\Demo\Helpdesk\Command\EscalateSlaCommand;
use Middag\Demo\Helpdesk\Tests\Support\DemoTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Retry\RetryStrategyInterface;

/**
 * The domain's own unrecoverable path: an SLA escalation for a ticket that no
 * longer exists skips the retries and lands in the failure transport, where
 * `messenger:failed:show` lists it.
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
    public function theAsyncTransportHasSymfonysRetryStrategy(): void
    {
        $strategy = $this->service('messenger.retry.multiplier_retry_strategy.async');

        self::assertInstanceOf(RetryStrategyInterface::class, $strategy);
    }
}
