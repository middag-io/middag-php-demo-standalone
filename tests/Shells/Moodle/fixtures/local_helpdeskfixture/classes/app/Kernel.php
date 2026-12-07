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

namespace local_helpdeskfixture\app;

use Closure;
use Middag\Framework\Bus\DependencyInjection\MessengerDefinitions;
use Middag\Framework\Http\Contract\CapabilityCheckerInterface;
use Middag\Framework\Http\HttpKernelFactory;
use Middag\Framework\Kernel\Container\HostVisibilityPass;
use Middag\Framework\Kernel\Container\KernelPasses;
use Middag\Framework\Kernel\FrameworkDefaults;
use Middag\Framework\Kernel\ServiceDiscovery;
use Middag\Moodle\Http\Contract\RouterInterface;
use Middag\Moodle\Runtime\Kernel as MoodleKernel;
use Middag\Moodle\Runtime\MoodleBootstrap;
use Middag\Moodle\Security\MoodleCapabilityMap;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\Routing\RouteCollection;

/**
 * The fixture's kernel: its own component, facade and Model slots, capability
 * map and gate, compiled fresh at each boot (a test fixture, never dumped).
 */
final class Kernel extends MoodleKernel
{
    public const string COMPONENT = 'local_helpdeskfixture';

    public const string ENTRY = '/local/helpdeskfixture/index.php';

    /** The fixture's capability map: its one key onto its own capability. */
    public const array CAPABILITIES = [ViewCapability::KEY => 'local/helpdeskfixture:view'];

    protected static function componentName(): string
    {
        return self::COMPONENT;
    }

    protected static function facadeBase(): string
    {
        return FixtureFacade::class;
    }

    protected static function modelBase(): string
    {
        return FixtureModel::class;
    }

    protected static function builder(): Closure
    {
        return static function (RouterInterface $router): ContainerBuilder {
            $builder = new ContainerBuilder();
            $builder->register(RouterInterface::class)->setSynthetic(true)->addTag(HostVisibilityPass::HOST_ENTRY_TAG);
            $builder->register(RouteCollection::class)->setSynthetic(true)->addTag(HostVisibilityPass::HOST_ENTRY_TAG);

            $facades = FrameworkDefaults::register($builder, [FixtureHookFacade::class], false);
            $builder->register(MoodleCapabilityMap::class, MoodleCapabilityMap::class)->setArguments([self::CAPABILITIES]);
            (new MoodleBootstrap(self::COMPONENT, failureTable: 'local_helpdeskfixture_failed', facadeBase: FixtureFacade::class))->configure($builder);
            HttpKernelFactory::register($builder);
            MessengerDefinitions::register($builder);
            $facades = [
                ...$facades,
                ...ServiceDiscovery::register($builder, dirname(__DIR__, 2), 'local_helpdeskfixture\\', [
                    ...ServiceDiscovery::DEFAULT_EXCLUDE,
                    'app/{Kernel,FixtureFacade,FixtureHookFacade,FixtureModel}.php',
                ], sourceDirectory: 'classes'),
            ];
            KernelPasses::register($builder, array_values(array_unique($facades)));
            // Read by TwoPluginsOneSiteTest: the fixture's own capability checker.
            $builder->getDefinition(CapabilityCheckerInterface::class)->setPublic(true);
            $builder->compile();

            $builder->set(RouterInterface::class, $router);

            $router->scanAnnotations($builder, FixtureController::class);
            $builder->set(RouteCollection::class, $router->getRoutes());

            return $builder;
        };
    }
}
