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

namespace Middag\Demo\Helpdesk\Tests\Shells\Moodle;

use advanced_testcase;
use Middag\Demo\Helpdesk\Persistence\Model\HelpdeskModel;
use Middag\Demo\Helpdesk\Schedule\RemindStaleTicketsCommand;
use Middag\Demo\Helpdesk\Schedule\SweepSlaCommand;
use Middag\Demo\Helpdesk\Shell\Moodle\Kernel;
use Middag\Framework\Bus\Schedule\RecurringCommandCatalog;
use Middag\Framework\Bus\Schedule\RecurringCommandDeclaration;
use Middag\Framework\Database\Contract\ConnectionAdapterInterface;
use Middag\Framework\Kernel\Container\EventDispatcherRegistrar;
use Middag\Framework\Persistence\Contract\ConnectionResolverInterface;
use Middag\Framework\Persistence\Model;
use PHPUnit\Framework\Attributes\CoversNothing;
use ReflectionProperty;

/**
 * The domain in the Moodle composition (DEMO-001, "Discovery" and
 * "Persistence"), the assertions DomainDiscoveryTest and HelpdeskModelSlotTest
 * make on the standalone composition: the catalogue lists both recurring
 * commands, and after the kernel boots, the `HelpdeskModel` slot holds the
 * kernel's connection, its container as the cast resolver and its event
 * dispatcher, set by the adapter's base kernel from the plugin Kernel's Model
 * base; the default `Model` slot holds no connection of the plugin.
 *
 * Runs in Moodle's PHPUnit against the installed plugin, never in the root suite.
 *
 * @internal
 */
#[CoversNothing]
final class DomainCompositionTest extends advanced_testcase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->resetAfterTest();
        Kernel::resetAll();
    }

    protected function tearDown(): void
    {
        Kernel::resetAll();
        parent::tearDown();
    }

    public function testBothSchedulesAreCatalogued(): void
    {
        Kernel::init();
        $catalog = Kernel::get(RecurringCommandCatalog::class);
        self::assertInstanceOf(RecurringCommandCatalog::class, $catalog);

        $commands = array_map(static fn (RecurringCommandDeclaration $declaration): string => $declaration->commandClass, $catalog->all());
        self::assertContains(SweepSlaCommand::class, $commands);
        self::assertContains(RemindStaleTicketsCommand::class, $commands);
    }

    public function testTheKernelWritesTheHelpdeskModelSlot(): void
    {
        Kernel::init();
        $container = Kernel::container();
        $connection = $container->get(ConnectionAdapterInterface::class);

        self::assertInstanceOf(ConnectionAdapterInterface::class, $connection);
        self::assertSame($connection, HelpdeskModel::getConnectionResolver()?->connection(), 'the kernel connection');
        self::assertSame($container, (new ReflectionProperty(HelpdeskModel::class, 'castResolver'))->getValue(), 'the kernel container as cast resolver');
        self::assertSame(EventDispatcherRegistrar::resolve($container), HelpdeskModel::getEventDispatcher(), 'the kernel event dispatcher');
    }

    public function testTheDefaultModelSlotHoldsNoConnectionOfThePlugin(): void
    {
        Kernel::init();
        $connection = Kernel::container()->get(ConnectionAdapterInterface::class);

        $resolver = Model::getConnectionResolver();
        self::assertTrue(!$resolver instanceof ConnectionResolverInterface || $resolver->connection() !== $connection, 'the default Model slot holds no connection of the plugin');
    }
}
