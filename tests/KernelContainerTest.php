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

use Middag\Demo\Helpdesk\Command\CreateTicketCommandHandler;
use Middag\Demo\Helpdesk\Http\TicketController;
use Middag\Demo\Helpdesk\Persistence\Repository\CustomerRepository;
use Middag\Demo\Helpdesk\Shell\Standalone\Console\InstallCommand;
use Middag\Demo\Helpdesk\Tests\Support\DemoTestCase;
use Middag\Framework\Database\Contract\ConnectionAdapterInterface;
use Middag\Framework\Http\Auth\SessionAuthenticator;
use Middag\Framework\Http\Auth\SessionCapabilityChecker;
use Middag\Framework\Http\Contract\AuthenticatorInterface;
use Middag\Framework\Http\Contract\CapabilityCheckerInterface;
use Middag\Framework\Kernel\Container\TestServiceContainerPass;
use Middag\Framework\Kernel\Contract\ConfigResolverInterface;
use Middag\Framework\Kernel\Contract\HookManagerInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Psr\Container\ContainerInterface;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Translation\Translator;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The compiled container of the standalone composition: one discovery over
 * the shell's `src/` and the domain module's directory, private services by
 * default, the framework's security bindings.
 *
 * @internal
 */
#[CoversNothing]
final class KernelContainerTest extends DemoTestCase
{
    #[Test]
    public function containerResolvesFrameworkContractsToOssDefaults(): void
    {
        self::assertInstanceOf(MessageBusInterface::class, $this->service(MessageBusInterface::class));
        self::assertInstanceOf(HttpKernelInterface::class, $this->container->get('http_kernel'));
        self::assertInstanceOf(HookManagerInterface::class, $this->service(HookManagerInterface::class));
        self::assertInstanceOf(ConnectionAdapterInterface::class, $this->service(ConnectionAdapterInterface::class));
    }

    #[Test]
    public function securityPortsAreTheFrameworkClasses(): void
    {
        self::assertInstanceOf(SessionAuthenticator::class, $this->service(AuthenticatorInterface::class));
        self::assertInstanceOf(SessionCapabilityChecker::class, $this->service(CapabilityCheckerInterface::class));
    }

    #[Test]
    public function discoveryRegistersTheDomainAndTheShellAsPrivateServices(): void
    {
        $locator = $this->container->get(TestServiceContainerPass::ID);
        self::assertInstanceOf(ContainerInterface::class, $locator);

        self::assertTrue($locator->has(CreateTicketCommandHandler::class), 'domain handler discovered');
        self::assertTrue($locator->has(CustomerRepository::class), 'domain repository discovered');
        self::assertTrue($locator->has(InstallCommand::class), 'shell console command discovered');
        self::assertFalse($this->container->has(CustomerRepository::class), 'services are private by default');
        self::assertTrue($this->container->has(TicketController::class), 'controllers are public for the controller resolver');
    }

    #[Test]
    public function envConfigResolverReadsUppercasedEnv(): void
    {
        $_ENV['DEMO_THING'] = 'xyz';
        $resolver = $this->service(ConfigResolverInterface::class);

        self::assertSame('xyz', $resolver->get('demo_thing'));
        self::assertSame('fallback', $resolver->get('totally_missing', null, 'fallback'));

        unset($_ENV['DEMO_THING']);
    }

    #[Test]
    public function theTranslatorIsSymfonysAndPassesUnknownIdsThrough(): void
    {
        $translator = $this->service(TranslatorInterface::class);

        self::assertInstanceOf(Translator::class, $translator);
        self::assertSame('hi bob', $translator->trans('hi %name%', ['%name%' => 'bob']));
    }
}
