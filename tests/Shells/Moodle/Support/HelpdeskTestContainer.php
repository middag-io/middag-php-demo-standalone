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

namespace Middag\Demo\Helpdesk\Tests\Shells\Moodle\Support;

use Middag\Demo\Helpdesk\Shell\Moodle\Bootstrap;
use Middag\Demo\Helpdesk\Shell\Moodle\Kernel;
use Middag\Framework\Http\Contract\AuthenticatorInterface;
use Middag\Framework\Http\Contract\CapabilityCheckerInterface;
use Middag\Framework\Http\HttpKernelFactory;
use Middag\Framework\Http\Security\CsrfTokenVerifierInterface;
use Middag\Moodle\Http\Contract\RouterInterface;
use Middag\Moodle\Http\Inertia\InertiaSharedProps;
use Middag\Moodle\Http\Routing\MoodleRouter;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\Routing\RouteCollection;

/**
 * The help-desk composition of the installed plugin, compiled for a test
 * with the security ids published, so a Moodle PHPUnit test reads the
 * bindings the plugin's kernel would hold. Runs inside a Moodle site only.
 */
final class HelpdeskTestContainer implements CompilerPassInterface
{
    /** The ids a test reads: the three ports, the gate, the listener, the dispatcher, the request stack, the adapter's shared props. */
    public const array PUBLISHED = [
        AuthenticatorInterface::class,
        CapabilityCheckerInterface::class,
        CsrfTokenVerifierInterface::class,
        HttpKernelFactory::ACCESS_GATE_ID,
        'middag.listener.route_access',
        'event_dispatcher',
        HttpKernelFactory::REQUEST_STACK_ID,
        InertiaSharedProps::class,
    ];

    public static function compile(): ContainerBuilder
    {
        global $CFG;

        $builder = Bootstrap::definitions($CFG->dirroot . '/local/middaghelpdesk');
        $builder->addCompilerPass(new self(), PassConfig::TYPE_BEFORE_OPTIMIZATION, -100);
        $builder->compile();

        $router = new MoodleRouter(Kernel::COMPONENT);
        $builder->set(RouterInterface::class, $router);
        $builder->set(RouteCollection::class, $router->getRoutes());

        return $builder;
    }

    public function process(ContainerBuilder $container): void
    {
        foreach (self::PUBLISHED as $id) {
            if ($container->hasAlias($id)) {
                $container->getAlias($id)->setPublic(true);
            } elseif ($container->hasDefinition($id)) {
                $container->getDefinition($id)->setPublic(true);
            }
        }
    }
}
