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

use FilesystemIterator;
use Middag\Demo\Helpdesk\Command\CreateTicketCommandHandler;
use Middag\Demo\Helpdesk\HelpdeskModule;
use Middag\Demo\Helpdesk\Hook\TicketHooks;
use Middag\Demo\Helpdesk\Http\TicketController;
use Middag\Demo\Helpdesk\Notification\MailOnTicketCreated;
use Middag\Demo\Helpdesk\Persistence\Model\Comment;
use Middag\Demo\Helpdesk\Persistence\Model\Tag;
use Middag\Demo\Helpdesk\Persistence\Model\Ticket;
use Middag\Demo\Helpdesk\Schedule\RemindStaleTicketsCommand;
use Middag\Demo\Helpdesk\Schedule\RemindStaleTicketsCommandHandler;
use Middag\Demo\Helpdesk\Schedule\SweepSlaCommand;
use Middag\Demo\Helpdesk\Schedule\SweepSlaCommandHandler;
use Middag\Demo\Helpdesk\Tests\Support\DemoTestCase;
use Middag\Framework\Bus\Schedule\RecurringCommandCatalog;
use Middag\Framework\Bus\Schedule\RecurringCommandDeclaration;
use Middag\Framework\Kernel\Container\TestServiceContainerPass;
use Middag\Framework\Kernel\Module\AbstractModule;
use Middag\Framework\Persistence\Contract\EntityTypeInterface;
use Middag\Framework\Persistence\Contract\EntityTypeRegistryInterface;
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
    public function nonServicesAreExcluded(): void
    {
        $container = DemoTestCase::compose()->container();
        $nonServices = [
            ...$this->classesUnder('Persistence/Model'),
            ...$this->classesUnder('Entity'),
            ...$this->classesUnder('Schema'),
            ...$this->classesUnder('Seed'),
        ];

        // domain/Entity/ is left out by the discovery's default exclude glob;
        // the other folders mark each concrete class with #[Exclude].
        $unmarked = array_filter(
            [...$this->classesUnder('Persistence/Model'), ...$this->classesUnder('Schema'), ...$this->classesUnder('Seed')],
            static function (string $class): bool {
                $reflection = new ReflectionClass($class);

                return !$reflection->isAbstract() && !$reflection->isInterface() && !$reflection->isTrait() && !$reflection->isEnum()
                    && $reflection->getAttributes(Exclude::class) === [];
            },
        );
        self::assertSame([], array_values($unmarked), 'every model, schema and seed class carries #[Exclude]');

        $registered = array_values(array_intersect($nonServices, $this->serviceIds($container)));
        self::assertSame([], $registered, 'no model, entity, schema or seed class is a service');

        $entityTypes = $container->get(TestServiceContainerPass::ID)->get(EntityTypeRegistryInterface::class);
        self::assertInstanceOf(EntityTypeRegistryInterface::class, $entityTypes);
        $types = array_map(static fn (EntityTypeInterface $type): string => $type->getEntityClass(), $entityTypes->all());
        self::assertSame(Ticket::class, $types['ticket'] ?? null, 'an excluded model with #[EntityType] is still an entity type');
        self::assertSame(Comment::class, $types['comment'] ?? null);
        self::assertSame(Tag::class, $types['tag'] ?? null);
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
