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

namespace Middag\Demo\Helpdesk\Tests\Shells\Standalone;

use Middag\Demo\Helpdesk\Tests\Support\DemoTestCase;
use Middag\Framework\Http\Auth\SessionAuthenticator;
use Middag\Framework\Http\Auth\SessionCapabilityChecker;
use Middag\Framework\Http\Contract\AuthenticatorInterface;
use Middag\Framework\Http\Contract\CapabilityCheckerInterface;
use Middag\Framework\Http\DependencyInjection\AccessConfigurationPass;
use Middag\Framework\Http\EventListener\RouteAccessListener;
use Middag\Framework\Http\HttpKernelFactory;
use Middag\Framework\Http\Security\AccessDefault;
use Middag\Framework\Http\Security\AccessGate;
use Middag\Framework\Http\Security\CsrfTokenVerifierInterface;
use Middag\Framework\Http\Security\SymfonyCsrfTokenVerifier;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use ReflectionProperty;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * The security bindings of the compiled standalone container: the three port
 * ids resolve to exactly the framework classes, with no decorator; the access
 * gate and the route access listener are the framework's, the listener runs on
 * `kernel.controller` at 128 over that gate; the access default is RequireLogin.
 *
 * @internal
 */
#[CoversNothing]
final class SecurityBindingsTest extends DemoTestCase
{
    #[Test]
    public function thePortsResolveToTheFrameworkClassesWithNoDecorator(): void
    {
        self::assertSame(SessionAuthenticator::class, $this->service(AuthenticatorInterface::class)::class);
        self::assertSame(SessionCapabilityChecker::class, $this->service(CapabilityCheckerInterface::class)::class);
        self::assertSame(SymfonyCsrfTokenVerifier::class, $this->service(CsrfTokenVerifierInterface::class)::class);
    }

    #[Test]
    public function theGateAndTheListenerAreTheFrameworkClasses(): void
    {
        $gate = $this->service(HttpKernelFactory::ACCESS_GATE_ID);

        self::assertSame(AccessGate::class, $gate::class);
        self::assertSame(RouteAccessListener::class, $this->routeAccessListener()::class);
        self::assertSame($gate, (new ReflectionProperty(RouteAccessListener::class, 'gate'))->getValue($this->routeAccessListener()), 'the listener decides through the compiled gate');
    }

    #[Test]
    public function routeAccessListenerIsOnKernelControllerAt128(): void
    {
        $dispatcher = $this->service('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);

        $found = [];
        foreach ($dispatcher->getListeners(KernelEvents::CONTROLLER) as $listener) {
            if (\is_array($listener) && $listener[0] instanceof RouteAccessListener) {
                $found[] = $dispatcher->getListenerPriority(KernelEvents::CONTROLLER, $listener);
            }
        }

        self::assertSame([128], $found, 'one route access listener, at priority 128');
        self::assertSame($this->routeAccessListener(), array_values(array_filter(
            $dispatcher->getListeners(KernelEvents::CONTROLLER),
            static fn (mixed $listener): bool => \is_array($listener) && $listener[0] instanceof RouteAccessListener,
        ))[0][0]);
    }

    #[Test]
    public function theAccessDefaultIsRequireLogin(): void
    {
        self::assertSame(AccessDefault::RequireLogin->name, $this->container->getParameter(AccessConfigurationPass::DEFAULT_PARAMETER));
        self::assertSame(AccessDefault::RequireLogin, (new ReflectionProperty(AccessGate::class, 'default'))->getValue($this->service(HttpKernelFactory::ACCESS_GATE_ID)));
    }

    protected function signsIn(): bool
    {
        return false;
    }

    private function routeAccessListener(): object
    {
        $listener = $this->service('middag.listener.route_access');
        \assert(\is_object($listener));

        return $listener;
    }
}
