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
use Middag\Demo\Helpdesk\Shell\Moodle\Facade\HelpdeskFacade;
use Middag\Demo\Helpdesk\Tests\Shells\Moodle\Support\HelpdeskTestContainer;
use Middag\Framework\Http\Auth\CapabilityRequirement;
use Middag\Framework\Http\Contract\AuthenticatorInterface;
use Middag\Framework\Http\Contract\CapabilityCheckerInterface;
use Middag\Framework\Http\DependencyInjection\AccessConfigurationPass;
use Middag\Framework\Http\EventListener\RouteAccessListener;
use Middag\Framework\Http\HttpKernelFactory;
use Middag\Framework\Http\Security\AccessDefault;
use Middag\Framework\Http\Security\AccessGate;
use Middag\Framework\Http\Security\CsrfTokenVerifierInterface;
use Middag\Framework\Kernel\Facade\FacadeSwapPass;
use Middag\Moodle\Http\Security\MoodleAuthenticator;
use Middag\Moodle\Http\Security\MoodleSesskeyVerifier;
use Middag\Moodle\Security\MoodleCapabilityChecker;
use PHPUnit\Framework\Attributes\CoversNothing;
use ReflectionProperty;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * The security bindings of the help-desk composition on Moodle (DEMO-002,
 * rule 12): the three port ids resolve to exactly the adapter classes, with
 * no decorator; the gate and the route access listener are the framework's,
 * the listener runs on `kernel.controller` at 128 over that gate; the access
 * default is RequireLogin.
 *
 * Runs in Moodle's PHPUnit against the installed plugin, never in the root
 * suite (phpunit.xml excludes it).
 *
 * @internal
 */
#[CoversNothing]
final class SecurityBindingsTest extends advanced_testcase
{
    public function testThePortsResolveToTheAdapterClassesWithNoDecorator(): void
    {
        $container = HelpdeskTestContainer::compile();

        self::assertSame(MoodleAuthenticator::class, $container->get(AuthenticatorInterface::class)::class);
        self::assertSame(MoodleCapabilityChecker::class, $container->get(CapabilityCheckerInterface::class)::class);
        self::assertSame(MoodleSesskeyVerifier::class, $container->get(CsrfTokenVerifierInterface::class)::class);
    }

    public function testTheGateAndTheListenerAreTheFrameworkClassesOnKernelControllerAt128(): void
    {
        $container = HelpdeskTestContainer::compile();
        $gate = $container->get(HttpKernelFactory::ACCESS_GATE_ID);
        $listener = $container->get('middag.listener.route_access');
        $dispatcher = $container->get('event_dispatcher');

        self::assertSame(AccessGate::class, $gate::class);
        self::assertSame(RouteAccessListener::class, $listener::class);
        self::assertSame($gate, (new ReflectionProperty(RouteAccessListener::class, 'gate'))->getValue($listener));
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);

        $priorities = [];
        foreach ($dispatcher->getListeners(KernelEvents::CONTROLLER) as $candidate) {
            if (\is_array($candidate) && $candidate[0] instanceof RouteAccessListener) {
                self::assertSame($listener, $candidate[0]);
                $priorities[] = $dispatcher->getListenerPriority(KernelEvents::CONTROLLER, $candidate);
            }
        }

        self::assertSame([128], $priorities);
    }

    public function testTheAccessDefaultIsRequireLogin(): void
    {
        $container = HelpdeskTestContainer::compile();

        // The Moodle composition sets no middag.access_default parameter: the
        // default is the one the gate is registered with.
        self::assertFalse($container->hasParameter(AccessConfigurationPass::DEFAULT_PARAMETER));
        self::assertSame(AccessDefault::RequireLogin, (new ReflectionProperty(AccessGate::class, 'default'))->getValue($container->get(HttpKernelFactory::ACCESS_GATE_ID)));
    }

    public function testTheFacadeBaseIsThePluginsOwnSoTheCompileRefusesAForeignSlot(): void
    {
        $container = HelpdeskTestContainer::compile();

        // MoodleBootstrap sets middag.facade_base from `facadeBase:`; without
        // it the framework's FacadeSwapPass would accept a facade on any slot.
        self::assertSame(HelpdeskFacade::class, $container->getParameter(FacadeSwapPass::FACADE_BASE_PARAMETER));
    }

    public function testAnUnmappedKeyIsDeniedAndLoggedWithTheKey(): void
    {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        $checker = HelpdeskTestContainer::compile()->get(CapabilityCheckerInterface::class);
        self::assertInstanceOf(CapabilityCheckerInterface::class, $checker);

        $log = tempnam(sys_get_temp_dir(), 'helpdesk-errlog-');
        self::assertIsString($log);
        $previous = ini_set('error_log', $log);

        try {
            self::assertFalse($checker->isGranted(CapabilityRequirement::from('helpdesk:unmapped')));
        } finally {
            ini_set('error_log', $previous === false ? '' : $previous);
        }

        $written = (string) file_get_contents($log);
        unlink($log);

        // The composition hands the kernel's error logger to the adapter's
        // checker: the line names the key, never the user.
        self::assertStringContainsString('helpdesk:unmapped', $written);
        self::assertStringNotContainsString((string) $user->username, $written);
    }
}
