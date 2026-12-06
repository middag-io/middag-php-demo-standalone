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

use Closure;
use Middag\Demo\Helpdesk\Shell\Standalone\Http\MaintenanceListener;
use Middag\Demo\Helpdesk\Tests\Support\DemoTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * No shell holds security code (DEMO-002, "Rules for every shell", rules 1 to
 * 5): no security port, gate or route access listener is implemented,
 * extended, decorated or re-aliased; every host call is in the row of its
 * file; no call is dynamic; login() and logout() are called by the standalone
 * LoginController only; no access opt-out outside it; the only shell listener
 * before the gate is MaintenanceListener. Each fixture under
 * Fixtures/ShellSecurity fails.
 *
 * @internal
 */
#[CoversNothing]
final class ShellHoldsNoSecurityCodeTest extends TestCase
{
    #[Test]
    public function noPortImplementationOrDecoration(): void
    {
        self::assertSame([], $this->problems(static fn (PhpFacts $facts): array => ShellSecurity::portProblems($facts)));
    }

    #[Test]
    public function callsStayInTheRowList(): void
    {
        $problems = [];
        $record = $this->record();

        foreach ($this->shells() as $target => $shell) {
            $classes = ShellTable::declaredClasses($shell);
            $classRows = ShellTable::classRows($record, $target);
            $fileRows = ShellTable::fileRows($record, $target);

            foreach (ShellTable::phpFiles($shell) as $relative => $path) {
                $allowed = ShellSecurity::rowCalls($fileRows[$relative]['calls'] ?? '');
                foreach (array_keys($classes, $relative, true) as $class) {
                    array_push($allowed, ...ShellSecurity::rowCalls($classRows[$class]['calls'] ?? ''));
                }

                foreach (ShellSecurity::callProblems(PhpFacts::of($path), $allowed) as $problem) {
                    $problems[] = 'shells/' . $target . '/' . $relative . ' ' . $problem;
                }
            }

            foreach ([...array_values($classRows), ...array_values($fileRows)] as $row) {
                foreach (ShellSecurity::forbiddenRowCalls($row['calls']) as $call) {
                    $problems[] = 'a ' . $target . ' row lists ' . $call;
                }
            }
        }

        self::assertSame([], $problems);
    }

    #[Test]
    public function noDynamicCall(): void
    {
        $problems = [];

        foreach ($this->files() as $relative => $path) {
            foreach (ShellSecurity::dynamicCallProblems($path) as $problem) {
                $problems[] = $relative . ' ' . $problem;
            }
        }

        self::assertSame([], $problems);
    }

    #[Test]
    public function loginOnlyInLoginController(): void
    {
        $root = DemoTestCase::projectRoot();
        $files = $this->files() + PhpFacts::phpFiles($root . '/domain');

        $problems = [];
        foreach ($files as $relative => $path) {
            foreach (ShellSecurity::loginProblems(PhpFacts::of($path), $relative) as $problem) {
                $problems[] = $relative . ' ' . $problem;
            }
        }
        self::assertSame([], $problems);

        $controller = PhpFacts::of($root . '/' . ShellSecurity::LOGIN_CONTROLLER);
        self::assertNotSame([], ShellSecurity::loginProblems($controller, 'shells/standalone/src/Other.php'), 'the check sees the calls of LoginController');
    }

    #[Test]
    public function noOptOutOutsideLogin(): void
    {
        $root = DemoTestCase::projectRoot();
        $files = $this->files() + PhpFacts::phpFiles($root . '/domain');

        $problems = [];
        foreach ($files as $relative => $path) {
            foreach (ShellSecurity::optOutProblems(PhpFacts::of($path), $relative) as $problem) {
                $problems[] = $relative . ' ' . $problem;
            }
        }
        self::assertSame([], $problems);

        $controller = PhpFacts::of($root . '/' . ShellSecurity::LOGIN_CONTROLLER);
        self::assertNotSame([], ShellSecurity::optOutProblems($controller, 'shells/standalone/src/Other.php'), 'the check sees the opt-out of LoginController');
    }

    #[Test]
    public function shellListenersAreTheListedOnes(): void
    {
        self::assertSame([], $this->problems(static fn (PhpFacts $facts, string $relative): array => ShellSecurity::listenerProblems($facts, $relative)));

        // Over the compiled standalone dispatcher: the shell's listeners before
        // the controller runs are MaintenanceListener on kernel.request at 255.
        $dispatcher = DemoTestCase::compose()->container()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);

        $shellListeners = [];
        foreach ([KernelEvents::REQUEST, KernelEvents::CONTROLLER, KernelEvents::CONTROLLER_ARGUMENTS, KernelEvents::VIEW] as $event) {
            foreach ($dispatcher->getListeners($event) as $listener) {
                $object = \is_array($listener) ? $listener[0] : $listener;
                if (\is_object($object) && str_starts_with($object::class, 'Middag\Demo\Helpdesk\Shell\\')) {
                    $shellListeners[] = $event . ' ' . $object::class . ' ' . $dispatcher->getListenerPriority($event, $listener);
                }
            }
        }

        self::assertSame([KernelEvents::REQUEST . ' ' . MaintenanceListener::class . ' 255'], $shellListeners);
    }

    #[Test]
    #[DataProvider('fixtures')]
    public function fixturesFail(string $fixture, string $expected): void
    {
        $path = __DIR__ . '/Fixtures/ShellSecurity/' . $fixture . '.php';
        $relative = 'shells/standalone/src/' . $fixture . '.php';
        $facts = PhpFacts::of($path);
        $problems = [
            ...ShellSecurity::portProblems($facts),
            ...ShellSecurity::callProblems($facts, []),
            ...ShellSecurity::dynamicCallProblems($path),
            ...ShellSecurity::loginProblems($facts, $relative),
            ...ShellSecurity::optOutProblems($facts, $relative),
            ...ShellSecurity::listenerProblems($facts, $relative),
        ];

        self::assertStringContainsString($expected, implode("\n", $problems), $fixture . ' must fail');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function fixtures(): iterable
    {
        yield 'implements the authenticator' => ['ImplementsTheAuthenticator', 'implements or extends AuthenticatorInterface'];

        yield 'extends the gate' => ['ExtendsTheAccessGate', 'implements or extends AccessGate'];

        yield 'decorates the checker' => ['DecoratesTheChecker', 'rewires CapabilityCheckerInterface in the container'];

        yield 're-aliases the verifier' => ['ReAliasesTheCsrfVerifier', 'rewires CsrfTokenVerifierInterface in the container'];

        yield 're-prioritises the listener' => ['ReprioritisesTheListener', 'names the service middag.listener.route_access'];

        yield 'host function' => ['CallsAHostFunction', 'calls require_login outside its row'];

        yield 'sensitive internal function' => ['CallsGetenv', 'calls getenv outside its row'];

        yield 'host static method' => ['CallsAHostStaticMethod', 'calls context_system::instance outside its row'];

        yield 'identity change' => ['CallsAnIdentityChange', 'changes the identity with wp_set_current_user'];

        yield 'bypass filter' => ['HoldsABypassFilterName', 'holds the filter name user_has_cap'];

        yield 'variable function' => ['CallsAVariableFunction', 'calls the variable function $callback()'];

        yield 'call_user_func with a string' => ['CallsCallUserFuncWithAString', 'calls call_user_func with a string'];

        yield 'variable method' => ['CallsAVariableMethod', 'calls a variable method'];

        yield 'variable static method' => ['CallsAVariableStaticMethod', 'calls a variable static method'];

        yield 'new on a variable' => ['NewOnAVariable', 'calls new on a variable'];

        yield 'login outside LoginController' => ['CallsLogin', 'calls login() outside the standalone LoginController'];

        yield 'logout outside LoginController' => ['CallsLogout', 'calls logout() outside the standalone LoginController'];

        yield 'login opt-out' => ['OptsOutOfLogin', 'declares #[Auth(login: false)] outside the standalone LoginController'];

        yield 'csrf opt-out' => ['DisablesCsrf', 'declares #[Csrf(disabled: true)]'];

        yield 'cors' => ['DeclaresCors', 'declares #[Cors]'];

        yield 'listener on kernel.controller' => ['ListensOnKernelController', 'listens on kernel.controller'];

        yield 'listener on kernel.view' => ['ListensOnKernelView', 'listens on kernel.controller, kernel.controller_arguments or kernel.view'];

        yield 'listener on kernel.request' => ['ListensOnKernelRequest', 'listens on kernel.request outside MaintenanceListener'];

        yield 'event subscriber' => ['SubscribesToEvents', 'declares an event subscriber'];
    }

    #[Test]
    public function forbiddenRowsFail(): void
    {
        self::assertSame(['wp_set_current_user'], ShellSecurity::forbiddenRowCalls('`getenv`, `wp_set_current_user()`'));
        self::assertSame(['core\session\manager::set_user'], ShellSecurity::forbiddenRowCalls('`\core\session\manager::set_user()`'));
        self::assertSame(['user_has_cap'], ShellSecurity::forbiddenRowCalls('`add_filter`, `user_has_cap`'));
    }

    #[Test]
    public function everyFixtureIsListed(): void
    {
        $listed = array_map(static fn (array $row): string => $row[0], iterator_to_array(self::fixtures(), false));
        $files = array_map(static fn (string $path): string => basename($path, '.php'), glob(__DIR__ . '/Fixtures/ShellSecurity/*.php') ?: []);
        sort($listed);
        sort($files);

        self::assertSame($files, $listed);
    }

    /**
     * @param Closure(PhpFacts, string): list<string> $check
     *
     * @return list<string>
     */
    private function problems(Closure $check): array
    {
        $problems = [];

        foreach ($this->files() as $relative => $path) {
            foreach ($check(PhpFacts::of($path), $relative) as $problem) {
                $problems[] = $relative . ' ' . $problem;
            }
        }

        return $problems;
    }

    /**
     * @return array<string, string> path from the project root => absolute path, for every PHP file of every shell
     */
    private function files(): array
    {
        $files = [];

        foreach ($this->shells() as $target => $shell) {
            foreach (ShellTable::phpFiles($shell) as $relative => $path) {
                $files['shells/' . $target . '/' . $relative] = $path;
            }
        }

        self::assertNotSame([], $files);

        return $files;
    }

    /**
     * @return array<string, string> target => shell folder
     */
    private function shells(): array
    {
        $shells = [];

        foreach (array_keys(ShellTable::TARGETS) as $target) {
            if (is_dir(DemoTestCase::projectRoot() . '/shells/' . $target)) {
                $shells[$target] = DemoTestCase::projectRoot() . '/shells/' . $target;
            }
        }

        return $shells;
    }

    private function record(): string
    {
        return (string) file_get_contents(DemoTestCase::projectRoot() . '/docs/decisions/DEMO-002-shell-boundary.md');
    }
}
