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

namespace Middag\Demo\Helpdesk\Tests\Domain;

use Middag\Demo\Helpdesk\Persistence\Model\HelpdeskModel;
use Middag\Demo\Helpdesk\Tests\Support\DemoTestCase;
use Middag\Framework\Database\Contract\ConnectionAdapterInterface;
use Middag\Framework\Kernel\Container\TestServiceContainerPass;
use Middag\Framework\Persistence\Contract\ConnectionResolverInterface;
use Middag\Framework\Persistence\Model;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use ReflectionProperty;

/**
 * After the standalone composition boots, the `HelpdeskModel` slot holds the
 * composition's connection, its compiled container as the cast resolver and
 * its event dispatcher, written by the domain binder that the shell module's
 * `boot()` calls; the default `Model` slot holds no connection of the demo
 * (DEMO-001, "Persistence"). The host targets run the same assertions against
 * their installed artifact.
 *
 * @internal
 */
#[CoversNothing]
final class HelpdeskModelSlotTest extends TestCase
{
    #[Test]
    public function theStandaloneBootWritesTheHelpdeskModelSlot(): void
    {
        $container = DemoTestCase::compose()->container();
        $locator = $container->get(TestServiceContainerPass::ID);
        self::assertInstanceOf(ContainerInterface::class, $locator);
        $connection = $locator->get(ConnectionAdapterInterface::class);

        self::assertSame($connection, HelpdeskModel::getConnectionResolver()?->connection(), 'the composition connection');
        self::assertSame($container, (new ReflectionProperty(HelpdeskModel::class, 'castResolver'))->getValue(), 'the compiled container as cast resolver');
        self::assertSame($container->get('event_dispatcher'), HelpdeskModel::getEventDispatcher(), 'the framework event dispatcher');
    }

    #[Test]
    public function theDefaultModelSlotHoldsNoConnectionOfTheDemo(): void
    {
        $container = DemoTestCase::compose()->container();
        $locator = $container->get(TestServiceContainerPass::ID);
        self::assertInstanceOf(ContainerInterface::class, $locator);
        $connection = $locator->get(ConnectionAdapterInterface::class);

        $resolver = Model::getConnectionResolver();
        self::assertTrue(!$resolver instanceof ConnectionResolverInterface || $resolver->connection() !== $connection, 'the default Model slot holds no connection of the demo');
    }
}
