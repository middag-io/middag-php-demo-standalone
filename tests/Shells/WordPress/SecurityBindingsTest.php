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

use Middag\Demo\Helpdesk\Shell\WordPress\Kernel;
use Middag\Framework\Http\Auth\CapabilityRequirement;
use Middag\Framework\Http\EventListener\RouteAccessListener;
use Middag\Framework\Http\Security\AccessDefault;
use Middag\Framework\Http\Security\AccessGate;
use Middag\Framework\Kernel\Container\EventDispatcherRegistrar;
use Middag\WordPress\Http\Auth\WpAuthenticator;
use Middag\WordPress\Http\WpRestKernel;
use Middag\WordPress\Security\WpCallbackGate;
use Middag\WordPress\Security\WpCapabilityChecker;
use Middag\WordPress\Security\WpNonceVerifier;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * The security bindings of the plugin's compiled container on WordPress
 * (DEMO-002, rule 12): the gate of the kernel's access listener, of the REST
 * entry and of the callback gate is one framework AccessGate, with the
 * adapter's authenticator, capability checker and nonce verifier and no
 * decorator; RouteAccessListener is the framework's, on kernel.controller at
 * 128; the access default is RequireLogin; an unmapped key is denied (the
 * adapter's checker logs that denial as a warning, which this test does not
 * assert; see DEMO-002, rule 8). The container is the booted plugin's: the
 * private ports are read through the host entries that hold them.
 *
 * @internal
 */
#[CoversNothing]
final class SecurityBindingsTest extends TestCase
{
    #[Test]
    public function thePortsResolveToTheAdapterClassesWithNoDecorator(): void
    {
        $gate = $this->gate();

        self::assertSame(WpAuthenticator::class, $this->property($gate, 'authenticator')::class);
        self::assertSame(WpCapabilityChecker::class, $this->property($gate, 'capabilities')::class);
        self::assertSame(WpNonceVerifier::class, $this->property($gate, 'csrf')::class);
    }

    #[Test]
    public function theRestEntryAndTheCallbackGateAskTheSameGate(): void
    {
        $rest = Kernel::get(WpRestKernel::class);
        $callbacks = Kernel::get(WpCallbackGate::class);

        self::assertSame($this->gate(), $this->property($rest, 'gate'));
        self::assertSame($this->gate(), $this->property($callbacks, 'gate'));
        self::assertSame(WpNonceVerifier::class, $this->property($callbacks, 'nonces')::class);
    }

    #[Test]
    public function theListenerIsTheFrameworksOnKernelControllerAt128(): void
    {
        $dispatcher = EventDispatcherRegistrar::resolve(Kernel::container());
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $priorities = [];

        foreach ($dispatcher->getListeners(KernelEvents::CONTROLLER) as $candidate) {
            if (\is_array($candidate) && $candidate[0] instanceof RouteAccessListener) {
                self::assertSame(RouteAccessListener::class, $candidate[0]::class);
                self::assertSame(AccessGate::class, $this->property($candidate[0], 'gate')::class);
                $priorities[] = $dispatcher->getListenerPriority(KernelEvents::CONTROLLER, $candidate);
            }
        }

        self::assertSame([128], $priorities);
    }

    #[Test]
    public function theAccessDefaultIsRequireLogin(): void
    {
        self::assertSame(AccessDefault::RequireLogin, $this->property($this->gate(), 'default'));
    }

    #[Test]
    public function anUnmappedKeyIsDenied(): void
    {
        $checker = $this->property($this->gate(), 'capabilities');
        self::assertInstanceOf(WpCapabilityChecker::class, $checker);
        wp_set_current_user(1);

        try {
            self::assertTrue($checker->isGranted(CapabilityRequirement::from('helpdesk:access')), 'the administrator holds the mapped key');
            self::assertFalse($checker->isGranted(CapabilityRequirement::from('helpdesk:unmapped')));
        } finally {
            wp_set_current_user(0);
        }
    }

    private function gate(): AccessGate
    {
        $listener = null;
        $dispatcher = EventDispatcherRegistrar::resolve(Kernel::container());

        foreach ($dispatcher->getListeners(KernelEvents::CONTROLLER) as $candidate) {
            if (\is_array($candidate) && $candidate[0] instanceof RouteAccessListener) {
                $listener = $candidate[0];
            }
        }

        self::assertInstanceOf(RouteAccessListener::class, $listener);
        $gate = $this->property($listener, 'gate');
        self::assertInstanceOf(AccessGate::class, $gate);

        return $gate;
    }

    private function property(object $object, string $name): mixed
    {
        return (new ReflectionProperty($object, $name))->getValue($object);
    }
}
