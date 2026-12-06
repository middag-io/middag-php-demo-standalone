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
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * `domain/` is host-free (DEMO-001, "The architecture tests"): it uses only the
 * allowed names, none of the refused names, calls, constructs, constants or
 * strings, and every file declares a symbol. Each refused entry has a fixture
 * under Fixtures/Domain that must make the scanner fail, so the guard cannot
 * silently pass.
 *
 * @internal
 */
#[CoversNothing]
final class DomainIsHostFreeTest extends TestCase
{
    #[Test]
    public function domainImportsOnlyAllowedNamespaces(): void
    {
        self::assertSame([], $this->domainProblems('[name]'));
    }

    #[Test]
    public function domainUsesNoRefusedFrameworkOrSymfonyClass(): void
    {
        self::assertSame([], $this->domainProblems('[refused]'));
    }

    #[Test]
    public function domainUsesNoFacade(): void
    {
        self::assertSame([], $this->domainProblems('[facade]'));
    }

    #[Test]
    public function domainCallsNoRefusedFunction(): void
    {
        self::assertSame([], $this->domainProblems('[call]'));
    }

    #[Test]
    public function domainUsesNoRefusedConstruct(): void
    {
        self::assertSame([], $this->domainProblems('[construct]'));
    }

    #[Test]
    public function domainUsesNoHostConstant(): void
    {
        self::assertSame([], $this->domainProblems('[constant]'));
    }

    #[Test]
    public function domainHoldsNoRefusedString(): void
    {
        self::assertSame([], $this->domainProblems('[string]'));
    }

    #[Test]
    public function domainFilesDeclareSymbolsOnly(): void
    {
        self::assertSame([], $this->domainProblems('[shape]'));
    }

    #[Test]
    public function theScannerReportsNothingElse(): void
    {
        self::assertSame([], DomainScanner::scanDirectory(\dirname(__DIR__, 2) . '/domain'));
    }

    #[Test]
    #[DataProvider('fixtures')]
    public function everyRefusedEntryFixtureFails(string $fixture, string $expected): void
    {
        $catalogue = str_starts_with($fixture, 'translations/');
        $problems = DomainScanner::scanFile(__DIR__ . '/Fixtures/Domain/' . $fixture, $catalogue);

        self::assertNotSame([], $problems, $fixture . ' must fail');
        self::assertStringContainsString($expected, implode("\n", $problems));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function fixtures(): iterable
    {
        // Names outside the allowed namespaces.
        yield 'moodle adapter import' => ['ImportsMoodleAdapter.php', '[name] imports Middag\Moodle\\'];

        yield 'wordpress adapter import' => ['ImportsWordPressAdapter.php', '[name] imports Middag\WordPress\\'];

        yield 'moodle core class' => ['UsesMoodleCoreClass.php', '[name] imports core\context\system'];

        yield 'non-internal global class' => ['NamesNonInternalGlobalClass.php', '[name] names moodle_url'];

        yield 'wordpress global class' => ['UsesWordPressGlobalClass.php', '[name] names WP_Query'];

        // Refused inside the allowed names.
        yield 'shell import' => ['ImportsTheShell.php', '[refused] imports Middag\Demo\Helpdesk\Shell\\'];

        yield 'framework runtime' => ['UsesTheRuntime.php', '[refused] imports Middag\Framework\Runtime\\'];

        yield 'access gate' => ['UsesTheAccessGate.php', '[refused] imports Middag\Framework\Http\Security\AccessGate'];

        yield 'session authenticator' => ['UsesTheSessionAuthenticator.php', '[refused] imports Middag\Framework\Http\Auth\SessionAuthenticator'];

        yield 'password hasher' => ['UsesThePasswordHasher.php', '[refused] imports Symfony\Component\PasswordHasher\\'];

        yield 'http client component' => ['UsesTheHttpClientComponent.php', '[refused] imports Symfony\Component\HttpClient\\'];

        yield 'container class' => ['UsesTheContainerBuilder.php', '[refused] imports Symfony\Component\DependencyInjection\ContainerBuilder'];

        // Facades.
        yield 'facade' => ['UsesAFacade.php', '[facade] imports Middag\Framework\Kernel\Facade\\'];

        // Refused calls.
        yield 'moodle function' => ['CallsMoodleFunction.php', '[call] calls the function require_login()'];

        yield 'wordpress function' => ['CallsWordPressFunction.php', '[call] calls the function wp_get_current_user()'];

        yield 'translation function' => ['CallsTranslationFunction.php', '[call] calls the function __()'];

        yield 'getService' => ['CallsGetService.php', '[call] calls the refused method getService()'];

        yield 'login method' => ['CallsLogin.php', '[call] calls the refused method login()'];

        yield 'isGranted on an untyped receiver' => ['CallsIsGrantedOnUntypedReceiver.php', '[call] calls isGranted()'];

        yield 'refused internal function' => ['CallsRefusedInternalFunction.php', '[call] calls the refused function getenv()'];

        yield 'session function' => ['CallsSessionFunction.php', '[call] calls the refused function session_start()'];

        yield 'remote literal' => ['ReadsRemoteLiteral.php', '[call] calls file_get_contents() on the literal https://'];

        // Refused constructs.
        yield 'global' => ['UsesGlobalDatabase.php', '[construct] uses `global`'];

        yield 'superglobal' => ['ReadsSessionSuperglobal.php', '[construct] reads the superglobal $_SESSION'];

        yield 'GLOBALS' => ['ReadsGlobalsArray.php', '[construct] reads the superglobal $GLOBALS'];

        yield 'eval' => ['UsesEval.php', '[construct] uses `eval`'];

        yield 'backtick' => ['UsesBacktick.php', '[construct] uses the backtick operator'];

        yield 'exit' => ['UsesExit.php', '[construct] uses `exit`'];

        yield 'variable function' => ['CallsVariableFunction.php', '[construct] calls the variable function $name()'];

        yield 'variable method' => ['CallsVariableMethod.php', '[construct] uses a variable static or method name'];

        yield 'new on a variable' => ['NewOnVariable.php', '[construct] uses `new` on a variable'];

        yield 'static property' => ['DeclaresStaticProperty.php', '[construct] declares a static property'];

        yield 'function-static variable' => ['DeclaresFunctionStaticVariable.php', '[construct] declares a static property or function-static variable'];

        yield 'require' => ['RequiresAFile.php', '[construct] uses `require`'];

        yield 'include' => ['IncludesAFile.php', '[construct] uses `include`'];

        // Refused constants.
        yield 'wordpress constant' => ['NamesHostConstant.php', '[constant] names the constant ABSPATH'];

        yield 'moodle constant' => ['NamesMoodleConstant.php', '[constant] names the constant MOODLE_INTERNAL'];

        yield 'config constant' => ['NamesConfigConstant.php', '[constant] names the constant CFG'];

        // Refused strings.
        yield 'wordpress string' => ['HoldsWordPressString.php', "[string] holds 'wp_insert_post'"];

        yield 'moodle class string' => ['HoldsMoodleClassString.php', '[string] holds \'core\\'];

        yield 'refused function string' => ['HoldsRefusedFunctionString.php', "[string] holds the refused name 'getenv'"];

        yield 'capabilities offset' => ['ReadsCapabilitiesOffset.php', '[string] uses `capabilities`'];

        // File shape.
        yield 'no symbol' => ['DeclaresNoSymbol.php', '[shape] declares no class'];

        yield 'catalogue without an array literal' => ['translations/helpdesk.en.php', '[shape] a catalogue file must return an array literal'];
    }

    /**
     * One generated fixture per refused internal function and refused method
     * name, read from the ADR list itself, so dropping a name from the scanner
     * fails its own case.
     */
    #[Test]
    #[DataProvider('refusedCallNames')]
    public function everyRefusedCallNameFixtureFails(string $call, string $expected): void
    {
        $path = tempnam(sys_get_temp_dir(), 'refused-call-');
        self::assertIsString($path);
        file_put_contents($path, "<?php\n\nnamespace Middag\\Demo\\Helpdesk\\Fixture;\n\nfinal class CallsRefusedName\n{\n    public function run(object \$receiver): mixed\n    {\n        return " . $call . ";\n    }\n}\n");

        try {
            $problems = DomainScanner::scanFile($path);
        } finally {
            unlink($path);
        }

        self::assertContains($expected, $problems);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function refusedCallNames(): iterable
    {
        $adr = (string) file_get_contents(\dirname(__DIR__, 2) . '/docs/decisions/DEMO-001-same-app-three-targets.md');
        self::assertSame(1, preg_match('/these internal functions: (.+?); and `file_get_contents`/', $adr, $functions));
        self::assertSame(1, preg_match('/a call to a method named (.+?) on any receiver;/', $adr, $methods));
        preg_match_all('/`([a-z_]+\*?)`/', $functions[1], $names);
        self::assertGreaterThan(30, \count($names[1]));

        // A prefix entry is exercised through one real function of its family.
        $prefixed = ['session_*' => 'session_start', 'curl_*' => 'curl_init', 'password_*' => 'password_hash', 'socket_*' => 'socket_create'];

        foreach ($names[1] as $name) {
            $function = $prefixed[$name] ?? $name;

            yield 'function ' . $name => [$function . '()', '[call] calls the refused function ' . $function . '()'];
        }

        preg_match_all('/`([A-Za-z]+)`/', $methods[1], $methodNames);

        foreach (['getService', ...$methodNames[1]] as $method) {
            yield 'method ' . $method => ['$receiver->' . $method . '()', '[call] calls the refused method ' . $method . '()'];
        }
    }

    #[Test]
    public function everyFixtureFileIsListed(): void
    {
        $listed = array_map(static fn (array $row): string => $row[0], iterator_to_array(self::fixtures()));
        $files = [];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__ . '/Fixtures/Domain', FilesystemIterator::SKIP_DOTS));

        foreach ($iterator as $file) {
            if ($file instanceof SplFileInfo) {
                $files[] = substr($file->getPathname(), \strlen(__DIR__ . '/Fixtures/Domain/'));
            }
        }

        sort($listed);
        sort($files);
        self::assertSame($files, $listed);
    }

    #[Test]
    public function theGrepOfTheAcceptanceCriterionIsEmpty(): void
    {
        $hits = [];
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(\dirname(__DIR__, 2) . '/domain', FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            if ($file instanceof SplFileInfo && preg_match('/Middag.(Moodle|WordPress)|global \$(DB|CFG|wpdb)/', (string) file_get_contents($file->getPathname())) === 1) {
                $hits[] = $file->getPathname();
            }
        }

        self::assertSame([], $hits, "git grep -n -E 'Middag.(Moodle|WordPress)|global \\$(DB|CFG|wpdb)' -- domain");
    }

    /**
     * @return list<string>
     */
    private function domainProblems(string $category): array
    {
        return array_values(array_filter(
            DomainScanner::scanDirectory(\dirname(__DIR__, 2) . '/domain'),
            static fn (string $problem): bool => str_contains($problem, ': ' . $category . ' '),
        ));
    }
}
