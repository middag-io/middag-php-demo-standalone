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

namespace Middag\Demo\Helpdesk\Tests\Shells\WordPress;

use Middag\Demo\Helpdesk\Persistence\Model\HelpdeskModel;
use Middag\Demo\Helpdesk\Schedule\RemindStaleTicketsCommand;
use Middag\Demo\Helpdesk\Schedule\SweepSlaCommand;
use Middag\Demo\Helpdesk\Shell\WordPress\Kernel;
use Middag\Framework\Bus\Schedule\RecurringCommandCatalog;
use Middag\Framework\Bus\Schedule\RecurringCommandDeclaration;
use Middag\Framework\Database\Contract\ConnectionAdapterInterface;
use Middag\Framework\Kernel\Container\EventDispatcherRegistrar;
use Middag\Framework\Persistence\Contract\ConnectionResolverInterface;
use Middag\Framework\Persistence\Model;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * The domain in the WordPress composition (DEMO-001, "Discovery" and
 * "Persistence"), the assertions DomainDiscoveryTest and HelpdeskModelSlotTest
 * make on the standalone composition: the catalogue lists both recurring
 * commands, and after the kernel boots, the `HelpdeskModel` slot holds the
 * kernel's connection, its container as the cast resolver and its event
 * dispatcher, set by the adapter's base kernel from the plugin Kernel's Model
 * base; the default `Model` slot holds no connection of the plugin. The
 * site booted the kernel on `plugins_loaded`.
 *
 * Runs with tests/Shells/WordPress/phpunit.xml on a site with the plugin
 * active, never in the root suite.
 *
 * @internal
 */
#[CoversNothing]
final class DomainCompositionTest extends TestCase
{
    #[Test]
    public function bothSchedulesAreCatalogued(): void
    {
        $catalog = Kernel::get(RecurringCommandCatalog::class);
        self::assertInstanceOf(RecurringCommandCatalog::class, $catalog);

        $commands = array_map(static fn (RecurringCommandDeclaration $declaration): string => $declaration->commandClass, $catalog->all());
        self::assertContains(SweepSlaCommand::class, $commands);
        self::assertContains(RemindStaleTicketsCommand::class, $commands);
    }

    #[Test]
    public function theKernelWritesTheHelpdeskModelSlot(): void
    {
        $container = Kernel::container();
        $connection = $container->get(ConnectionAdapterInterface::class);

        self::assertInstanceOf(ConnectionAdapterInterface::class, $connection);
        self::assertSame($connection, HelpdeskModel::getConnectionResolver()?->connection(), 'the kernel connection');
        self::assertSame($container, (new ReflectionProperty(HelpdeskModel::class, 'castResolver'))->getValue(), 'the kernel container as cast resolver');
        self::assertSame(EventDispatcherRegistrar::resolve($container), HelpdeskModel::getEventDispatcher(), 'the kernel event dispatcher');
    }

    #[Test]
    public function theDefaultModelSlotHoldsNoConnectionOfThePlugin(): void
    {
        $connection = Kernel::container()->get(ConnectionAdapterInterface::class);

        $resolver = Model::getConnectionResolver();
        self::assertTrue(!$resolver instanceof ConnectionResolverInterface || $resolver->connection() !== $connection, 'the default Model slot holds no connection of the plugin');
    }
}
