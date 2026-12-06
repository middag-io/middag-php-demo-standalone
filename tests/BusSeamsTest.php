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

use Middag\Demo\Helpdesk\Shell\Standalone\Command\WorkerPingCommand;
use Middag\Demo\Helpdesk\Shell\Standalone\Command\WorkerPingCommandHandler;
use Middag\Demo\Helpdesk\Tests\Support\Container\FailingProbeCommand;
use Middag\Demo\Helpdesk\Tests\Support\Container\ProbeModule;
use Middag\Demo\Helpdesk\Tests\Support\DemoTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;

/**
 * The worker side of the composition: Symfony's `messenger:consume` over the
 * durable Doctrine transport, the failure transport and its commands.
 *
 * @internal
 */
#[CoversNothing]
final class BusSeamsTest extends DemoTestCase
{
    #[Test]
    public function anUnrecoverableFailureGoesToTheFailureTransport(): void
    {
        $this->service(MessageBusInterface::class)->dispatch(new FailingProbeCommand('disk full'));
        self::assertSame(1, $this->queued());

        $this->drain();

        self::assertSame(0, $this->queued());
        self::assertSame(1, $this->queued('failed'));

        [$code, $output] = $this->console('messenger:failed:show');
        self::assertSame(0, $code, $output);
        self::assertStringContainsString(FailingProbeCommand::class, $output);
    }

    #[Test]
    public function theWorkerPingIsHandledInlineAndAnswersItsToken(): void
    {
        $envelope = $this->service(MessageBusInterface::class)->dispatch(new WorkerPingCommand('t-1'));

        self::assertSame('pong:t-1', $envelope->last(HandledStamp::class)?->getResult());
        self::assertSame(['t-1'], $this->service(WorkerPingCommandHandler::class)->seen());
    }

    #[Test]
    public function theConsoleListsTheMessengerAndSchedulerCommands(): void
    {
        [$code, $output] = $this->console('list');

        self::assertSame(0, $code);
        foreach (['messenger:consume', 'messenger:failed:show', 'messenger:failed:retry', 'messenger:setup-transports', 'debug:scheduler', 'install:db', 'seed:demo', 'migrate:discover'] as $command) {
            self::assertStringContainsString($command, $output);
        }
    }

    protected function extraModules(): array
    {
        return [ProbeModule::class];
    }
}
