<?php

declare(strict_types=1);

/**
 * middag-io/demo-standalone — standalone proof harness for the MIDDAG OSS stack.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Demo\Helpdesk\Tests\Domain;

use FilesystemIterator;
use Middag\Demo\Helpdesk\Command\CreateTicketCommandHandler;
use Middag\Demo\Helpdesk\HelpdeskModule;
use Middag\Demo\Helpdesk\Hook\TicketHooks;
use Middag\Demo\Helpdesk\Http\TicketController;
use Middag\Demo\Helpdesk\Notification\MailOnTicketCreated;
use Middag\Demo\Helpdesk\Schedule\RemindStaleTicketsCommand;
use Middag\Demo\Helpdesk\Schedule\RemindStaleTicketsCommandHandler;
use Middag\Demo\Helpdesk\Schedule\SweepSlaCommand;
use Middag\Demo\Helpdesk\Schedule\SweepSlaCommandHandler;
use Middag\Demo\Helpdesk\Tests\Support\DemoTestCase;
use Middag\Framework\Bus\Schedule\RecurringCommandCatalog;
use Middag\Framework\Bus\Schedule\RecurringCommandDeclaration;
use Middag\Framework\Kernel\Container\TestServiceContainerPass;
use Middag\Framework\Kernel\Module\AbstractModule;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use SplFileInfo;
use Symfony\Component\DependencyInjection\Attribute\Exclude;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\DependencyInjection\ServiceLocator;

/**
 * Discovery of the domain in the standalone composition (DEMO-001,
 * "Discovery"): `HelpdeskModule` is the one entry that registers the domain;
 * the compiled container holds its controllers, handlers, listeners, recurring
 * commands and hooks; the catalogue lists both recurring commands. The host compositions run the
 * same assertions in their own runtime.
 *
 * @internal
 */
#[CoversNothing]
final class DomainDiscoveryTest extends TestCase
{
    #[Test]
    public function theDomainCompilesInEveryComposition(): void
    {
        $container = DemoTestCase::compose()->container();
        $ids = $this->serviceIds($container);

        self::assertSame([HelpdeskModule::class], $this->domainModules(), 'HelpdeskModule is the one module of the domain');
        self::assertSame(1, substr_count((string) file_get_contents(DemoTestCase::projectRoot() . '/shells/standalone/app.php'), 'HelpdeskModule::class'), 'app.php lists HelpdeskModule once');

        self::assertTrue($container->has(TicketController::class), 'a domain controller');
        self::assertContains(CreateTicketCommandHandler::class, $ids, 'a domain command handler');
        self::assertContains(SweepSlaCommandHandler::class, $ids, 'a recurring command handler');
        self::assertContains(RemindStaleTicketsCommandHandler::class, $ids, 'a recurring command handler');
        self::assertContains(MailOnTicketCreated::class, $ids, 'a domain listener');
        self::assertContains(TicketHooks::class, $ids, 'a domain hook register');
    }

    #[Test]
    public function bothSchedulesAreCatalogued(): void
    {
        $catalog = DemoTestCase::compose()->container()->get(RecurringCommandCatalog::class);
        self::assertInstanceOf(RecurringCommandCatalog::class, $catalog);

        $commands = array_map(static fn (RecurringCommandDeclaration $declaration): string => $declaration->commandClass, $catalog->all());
        self::assertContains(SweepSlaCommand::class, $commands);
        self::assertContains(RemindStaleTicketsCommand::class, $commands);

        $excluded = array_filter(
            [...$this->classesUnder('Command'), ...$this->classesUnder('Schedule')],
            static fn (string $class): bool => (new ReflectionClass($class))->getAttributes(Exclude::class) !== [],
        );
        self::assertSame([], array_values($excluded), 'no command or schedule class carries #[Exclude]');
    }

    /**
     * Every service id of the compiled container, public or private.
     *
     * @return list<string>
     */
    private function serviceIds(object $container): array
    {
        self::assertInstanceOf(Container::class, $container);
        $locator = $container->get(TestServiceContainerPass::ID);
        self::assertInstanceOf(ServiceLocator::class, $locator);

        return array_values(array_unique([...$container->getServiceIds(), ...array_keys($locator->getProvidedServices())]));
    }

    /**
     * @return list<string>
     */
    private function domainModules(): array
    {
        return array_values(array_filter($this->classesUnder(''), static fn (string $class): bool => is_subclass_of($class, AbstractModule::class)));
    }

    /**
     * @return list<class-string>
     */
    private function classesUnder(string $folder): array
    {
        $root = DemoTestCase::projectRoot() . '/domain';
        $directory = rtrim($root . '/' . $folder, '/');
        $classes = [];
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            if ($file instanceof SplFileInfo && $file->getExtension() === 'php' && !str_contains($file->getPathname(), '/translations/')) {
                $class = 'Middag\Demo\Helpdesk\\' . str_replace('/', '\\', substr($file->getPathname(), \strlen($root) + 1, -4));
                if (class_exists($class) || interface_exists($class) || trait_exists($class) || enum_exists($class)) {
                    $classes[] = $class;
                }
            }
        }

        sort($classes);

        return $classes;
    }
}
