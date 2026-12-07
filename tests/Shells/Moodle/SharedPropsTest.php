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
use Middag\Demo\Helpdesk\Shell\Moodle\Bootstrap;
use Middag\Demo\Helpdesk\Shell\Moodle\Kernel;
use Middag\Demo\Helpdesk\Shell\Moodle\Navigation\MoodleNavigation;
use Middag\Demo\Helpdesk\Tests\Shells\Moodle\Support\HelpdeskTestContainer;
use Middag\Framework\Http\Contract\CapabilityCheckerInterface;
use Middag\Framework\Http\Inertia\SharedPropsProviderInterface;
use Middag\Moodle\Http\Contract\RouterInterface;
use Middag\Moodle\Http\Inertia\InertiaSharedProps;
use Middag\Moodle\Http\Routing\MoodleRouter;
use PHPUnit\Framework\Attributes\CoversNothing;
use Symfony\Component\HttpFoundation\Request;

/**
 * The Inertia shared props of the help desk on Moodle: a shared prop has one
 * provider, and the adapter's owns `auth`, `navigation`, `theme`, `scope` and
 * `locale`, so the domain's provider is not in the composition; the app
 * navigation reaches the adapter through the navigation registry, with only
 * the routes the plugin serves.
 *
 * Runs in Moodle's PHPUnit against the installed plugin, never in the root suite.
 *
 * @internal
 */
#[CoversNothing]
final class SharedPropsTest extends advanced_testcase
{
    public function testTheAdapterIsTheOnlySharedPropsProvider(): void
    {
        $providers = array_keys(HelpdeskTestContainer::compile()->findTaggedServiceIds(SharedPropsProviderInterface::TAG));

        self::assertSame([InertiaSharedProps::class], $providers);
    }

    public function testTheAppNavigationHoldsOnlyTheRoutesThePluginServes(): void
    {
        $this->resetAfterTest();
        $this->setAdminUser();
        $container = HelpdeskTestContainer::compile();
        $checker = $container->get(CapabilityCheckerInterface::class);
        self::assertInstanceOf(CapabilityCheckerInterface::class, $checker);

        $router = new MoodleRouter(Kernel::COMPONENT);
        foreach (Bootstrap::CONTROLLERS as $controller) {
            $router->scanAnnotations($container, $controller);
        }

        $tree = MoodleNavigation::registry($router, $checker)->build('tickets.index')->jsonSerialize();
        $keys = array_column($tree['tree'], 'key');

        self::assertContains('tickets', $keys);
        self::assertNotContains('coverage', $keys, 'the plugin serves no coverage route');
        self::assertSame('tickets', $tree['activeKey']);
    }

    public function testTheAdapterBuildsTheAppNavigationThroughTheBinding(): void
    {
        $this->resetAfterTest();
        $this->setAdminUser();
        $container = HelpdeskTestContainer::compile();
        $router = $container->get(RouterInterface::class);
        self::assertInstanceOf(MoodleRouter::class, $router);
        foreach (Bootstrap::CONTROLLERS as $controller) {
            $router->scanAnnotations($container, $controller);
        }

        $props = $container->get(InertiaSharedProps::class);
        self::assertInstanceOf(InertiaSharedProps::class, $props);
        $request = Request::create('/tickets');
        $request->attributes->set('_route', 'tickets.index');

        $tree = $props->navigation($request)->jsonSerialize();
        $keys = array_column($tree['tree'], 'key');

        self::assertContains('tickets', $keys, 'the help desk items reach the adapter');
        self::assertNotContains('coverage', $keys);
        self::assertSame('tickets', $tree['activeKey']);
    }
}
