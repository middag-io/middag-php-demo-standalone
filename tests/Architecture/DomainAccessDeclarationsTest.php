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

namespace Middag\Demo\Helpdesk\Tests\Architecture;

use FilesystemIterator;
use Middag\Demo\Helpdesk\Tests\Support\DemoTestCase;
use Middag\Framework\Http\Attribute\Auth;
use Middag\Framework\Http\Attribute\Cors;
use Middag\Framework\Http\Contract\CapabilityDefinitionInterface;
use Middag\Framework\Http\HttpKernelFactory;
use Middag\Framework\Http\Security\AccessRequirementReader;
use Middag\Framework\Http\Security\RouteAccessReport;
use Middag\Framework\Http\Security\RouteAccessRow;
use Middag\Framework\Persistence\Event\ModelEvent;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use SplFileInfo;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\RouteCollection;

/**
 * The access declarations of the standalone composition (DEMO-001, "Controllers
 * and access"; DEMO-002, "Access declarations"): over the compiled routes, read
 * with `RouteAccessReport` as the gate reads them, no route depends on the
 * default, none is CSRF-exempt, the public routes are exactly the listed ones,
 * every other route is `login+capability` and every key is a domain definition.
 * A parser part reads `domain/` for what the report cannot see.
 *
 * @internal
 */
#[CoversNothing]
final class DomainAccessDeclarationsTest extends TestCase
{
    /** The public routes of the standalone target: the domain's one, then the shell's login routes. */
    private const array PUBLIC_ROUTES = ['help.index GET', 'login POST', 'login.form GET', 'logout POST'];

    #[Test]
    public function noDefaultSource(): void
    {
        self::assertSame([], $this->names(array_filter($this->rows(), static fn (RouteAccessRow $row): bool => $row->dependsOnTheDefault())));
    }

    #[Test]
    public function noCsrfExempt(): void
    {
        $rows = $this->rows();

        self::assertNotSame([], array_filter($rows, static fn (RouteAccessRow $row): bool => RouteAccessRow::CSRF_CHECKED === $row->csrf), 'the CSRF step applies');
        self::assertSame([], $this->names(array_filter($rows, static fn (RouteAccessRow $row): bool => $row->isCsrfExempt())));
    }

    #[Test]
    public function publicRoutesAreTheListedOnes(): void
    {
        $public = [];

        foreach ($this->rows() as $row) {
            if ('public' === $row->access) {
                foreach ($row->methods ?: ['ANY'] as $method) {
                    $public[] = $row->name . ' ' . $method;
                }
            }
        }

        sort($public);
        self::assertSame(self::PUBLIC_ROUTES, $public);
    }

    #[Test]
    public function everyProtectedRouteNamesACapability(): void
    {
        self::assertSame([], $this->names(array_filter($this->rows(), static fn (RouteAccessRow $row): bool => 'public' !== $row->access && 'login+capability' !== $row->access)));
    }

    #[Test]
    public function everyCapabilityKeyIsADefinition(): void
    {
        $definitions = $this->definitionKeys();
        $unknown = [];

        self::assertSame(['helpdesk:access', 'helpdesk:supervise'], $definitions);

        foreach ($this->rows() as $row) {
            foreach (array_diff($row->capabilities, $definitions) as $key) {
                $unknown[] = $row->name . ': ' . $key;
            }
        }

        self::assertSame([], $unknown);
    }

    #[Test]
    public function noKernelListenerBeforeTheGate(): void
    {
        $refused = [];

        foreach ($this->domainClasses() as $class) {
            foreach ($this->listenedEvents($class) as $event) {
                $allowed = KernelEvents::RESPONSE === $event
                    || ResponseEvent::class === $event
                    || str_starts_with($event, 'Middag\Demo\Helpdesk\Event\\')
                    || is_a($event, ModelEvent::class, true);

                if (!$allowed) {
                    $refused[] = $class . ' listens to ' . $event;
                }
            }
        }

        self::assertSame([], $refused);
    }

    #[Test]
    public function noEventSubscriberInDomain(): void
    {
        self::assertSame([], array_values(array_filter($this->domainClasses(), static fn (string $class): bool => is_subclass_of($class, EventSubscriberInterface::class))));
    }

    #[Test]
    public function noCorsInDomain(): void
    {
        $found = [];

        foreach ($this->domainClasses() as $class) {
            $reflection = new ReflectionClass($class);
            if ($reflection->getAttributes(Cors::class) !== []) {
                $found[] = $class;
            }

            foreach ($reflection->getMethods() as $method) {
                if ($method->getAttributes(Cors::class) !== []) {
                    $found[] = $class . '::' . $method->getName();
                }
            }
        }

        self::assertSame([], $found);
    }

    /**
     * No domain #[Auth] carries a scope: not through `context` or `instanceId`,
     * not through the `contextlevel` or `instanceid` options of a requirement,
     * and not through the `capabilityOptions()` of a capability definition,
     * whether the definition is named by the attribute or only declared.
     */
    #[Test]
    public function noScopeInDomainAuth(): void
    {
        self::assertSame([], $this->scopedTargets($this->domainClasses()));
    }

    /**
     * @param class-string $class
     */
    #[Test]
    #[DataProvider('scopedAuthFixtures')]
    public function noScopeInDomainAuthFailsOnItsFixtures(string $class, string $expected): void
    {
        require_once __DIR__ . '/Fixtures/AuthScope/ScopedDefinition.php';

        require_once __DIR__ . '/Fixtures/AuthScope/' . substr($class, (int) strrpos($class, '\\') + 1) . '.php';

        self::assertContains($expected, $this->scopedTargets([$class]));
    }

    /**
     * @return iterable<string, array{class-string, string}>
     */
    public static function scopedAuthFixtures(): iterable
    {
        $namespace = 'Middag\Demo\Helpdesk\Fixture\AuthScope\\';

        yield 'context argument' => [$namespace . 'ScopeInAuthContext', $namespace . 'ScopeInAuthContext::show: #[Auth] context or instanceId'];

        yield 'requirement options' => [$namespace . 'ScopeInRequirementOptions', $namespace . 'ScopeInRequirementOptions::show: requirement options'];

        yield 'instance id alone in requirement options' => [$namespace . 'InstanceIdInRequirementOptions', $namespace . 'InstanceIdInRequirementOptions: requirement options'];

        yield 'definition object' => [$namespace . 'ScopeInDefinitionObject', $namespace . 'ScopeInDefinitionObject::show: capabilityOptions()'];

        yield 'definition class' => [$namespace . 'ScopeInDefinitionClass', $namespace . 'ScopeInDefinitionClass::show: capabilityOptions()'];

        yield 'declared definition' => [$namespace . 'ScopedDefinition', $namespace . 'ScopedDefinition: capabilityOptions()'];
    }

    /**
     * @param list<class-string> $classes
     *
     * @return list<string> each target that carries a scope, with the source of the scope
     */
    private function scopedTargets(array $classes): array
    {
        $found = [];

        foreach ($classes as $class) {
            $reflection = new ReflectionClass($class);

            if ($reflection->implementsInterface(CapabilityDefinitionInterface::class) && $this->definitionHasScope($class)) {
                $found[] = $class . ': capabilityOptions()';
            }

            $targets = [$class => $reflection->getAttributes(Auth::class)];

            foreach ($reflection->getMethods() as $method) {
                $targets[$class . '::' . $method->getName()] = $method->getAttributes(Auth::class);
            }

            foreach ($targets as $target => $attributes) {
                foreach ($attributes as $attribute) {
                    $arguments = $attribute->getArguments();
                    if (\array_key_exists('context', $arguments) || \array_key_exists('instanceId', $arguments) || \array_key_exists(2, $arguments) || \array_key_exists(3, $arguments)) {
                        $found[] = $target . ': #[Auth] context or instanceId';
                    }

                    foreach ($attribute->newInstance()->requirements as $requirement) {
                        if ($this->hasScopeKey($requirement->options)) {
                            $found[] = $target . ': requirement options';
                        }

                        $definition = $requirement->definition ?? ($requirement->definitionClass !== null ? $this->instantiate($requirement->definitionClass) : null);
                        if ($definition instanceof CapabilityDefinitionInterface && $this->hasScopeKey($definition->capabilityOptions())) {
                            $found[] = $target . ': capabilityOptions()';
                        }
                    }
                }
            }
        }

        return $found;
    }

    /**
     * @param class-string $class
     */
    private function definitionHasScope(string $class): bool
    {
        $definition = $this->instantiate($class);

        return $definition instanceof CapabilityDefinitionInterface && $this->hasScopeKey($definition->capabilityOptions());
    }

    /**
     * @param class-string $class
     */
    private function instantiate(string $class): object
    {
        $reflection = new ReflectionClass($class);
        $constructor = $reflection->getConstructor();

        self::assertTrue($reflection->isInstantiable() && (!$constructor instanceof ReflectionMethod || $constructor->getNumberOfRequiredParameters() === 0), $class . ' must be built without arguments so its capabilityOptions() can be read');

        return $reflection->newInstance();
    }

    /**
     * @param array<string, mixed> $options
     */
    private function hasScopeKey(array $options): bool
    {
        return \array_key_exists('contextlevel', $options) || \array_key_exists('instanceid', $options);
    }

    /**
     * @return list<RouteAccessRow>
     */
    private function rows(): array
    {
        $container = DemoTestCase::compose()->container();
        $locator = $container->get('test.service_container');
        self::assertInstanceOf(ContainerInterface::class, $locator);
        $routes = $locator->get(RouteCollection::class);
        $reader = $locator->get(HttpKernelFactory::ACCESS_READER_ID);
        self::assertInstanceOf(RouteCollection::class, $routes);
        self::assertInstanceOf(AccessRequirementReader::class, $reader);

        $rows = RouteAccessReport::fromRoutes($routes, $reader, authenticatorBound: true, sessionBound: true);
        self::assertNotSame([], $rows);

        return $rows;
    }

    /**
     * @param array<RouteAccessRow> $rows
     *
     * @return list<string>
     */
    private function names(array $rows): array
    {
        return array_values(array_map(static fn (RouteAccessRow $row): string => $row->name . ' (' . $row->access . ', ' . $row->source . ', csrf ' . $row->csrf . ')', $rows));
    }

    /**
     * @return list<string>
     */
    private function definitionKeys(): array
    {
        $keys = [];

        foreach ($this->domainClasses() as $class) {
            if (is_subclass_of($class, CapabilityDefinitionInterface::class) && !(new ReflectionClass($class))->isAbstract()) {
                $keys[] = (new $class())->capabilityReference()->key;
            }
        }

        sort($keys);

        return $keys;
    }

    /**
     * The event names a domain class listens to, named on the attribute or
     * inferred from the type of the listener method's first argument.
     *
     * @return list<string>
     */
    private function listenedEvents(string $class): array
    {
        $reflection = new ReflectionClass($class);
        $events = [];
        $declarations = [];

        foreach ($reflection->getAttributes(AsEventListener::class) as $attribute) {
            $declarations[] = [$attribute->newInstance(), null];
        }

        foreach ($reflection->getMethods() as $method) {
            foreach ($method->getAttributes(AsEventListener::class) as $attribute) {
                $declarations[] = [$attribute->newInstance(), $method];
            }
        }

        foreach ($declarations as [$listener, $method]) {
            if (null !== $listener->event) {
                $events[] = $listener->event;

                continue;
            }

            $name = $listener->method ?? ($method?->getName() ?? '__invoke');
            $target = $method ?? ($reflection->hasMethod($name) ? $reflection->getMethod($name) : null);
            $type = $target instanceof ReflectionMethod ? ($target->getParameters()[0] ?? null)?->getType() : null;
            $events[] = $type instanceof ReflectionNamedType ? $type->getName() : '(unknown)';
        }

        return $events;
    }

    /**
     * @return list<class-string>
     */
    private function domainClasses(): array
    {
        $root = \dirname(__DIR__, 2) . '/domain';
        $classes = [];
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));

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
