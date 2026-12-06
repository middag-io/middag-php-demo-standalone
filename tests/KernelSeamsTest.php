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
use Middag\Demo\Helpdesk\Persistence\Model\Ticket;
use Middag\Demo\Helpdesk\Shell\Standalone\Hook\DemoHookfileLoader;
use Middag\Demo\Helpdesk\Shell\Standalone\Maintenance\FlagFileMaintenanceGate;
use Middag\Demo\Helpdesk\Tests\Support\DemoTestCase;
use Middag\Framework\Kernel\Contract\MaintenanceGateInterface;
use Middag\Framework\Kernel\ShutdownCleanup;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;

/**
 * The shell seams around the kernel: the maintenance gate, the hookfiles and
 * the shutdown cleanup.
 *
 * @internal
 */
#[CoversNothing]
final class KernelSeamsTest extends DemoTestCase
{
    #[Test]
    public function theMaintenanceGateIsTheFlagFileAndOpenByDefault(): void
    {
        self::assertInstanceOf(FlagFileMaintenanceGate::class, $this->service(MaintenanceGateInterface::class));
        self::assertFalse($this->service(MaintenanceGateInterface::class)->isUnderMaintenance());
    }

    #[Test]
    public function hookfileCapsTheSubjectAtTheColumnLength(): void
    {
        $hooks = self::projectRoot() . '/shells/standalone/hooks';
        $loader = new DemoHookfileLoader($hooks);
        self::assertContains($hooks . '/subject-length.php', $loader->discover());
        self::assertFalse($loader->load(__FILE__), 'a file outside hooks/ is refused');

        $envelope = $this->service(MessageBusInterface::class)
            ->dispatch(new CreateTicketCommand(subject: str_repeat('a', 250), customerId: 1));
        $ticket = Ticket::findOrFail((int) $envelope->last(HandledStamp::class)?->getResult());

        self::assertSame(200, mb_strlen((string) $ticket->subject));
    }

    #[Test]
    public function shutdownCleanupRunsEveryCallbackInReverseOrder(): void
    {
        $ran = [];
        $cleanup = new ShutdownCleanup();
        $cleanup->addCleanup(static function () use (&$ran): void { $ran[] = 'first'; }, 'first');
        $cleanup->addCleanup(static function () use (&$ran): void { $ran[] = 'second'; }, 'second');

        $cleanup->run();

        self::assertSame(['second', 'first'], $ran, 'cleanups run last-registered first');
    }
}
