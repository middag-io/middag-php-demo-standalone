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
use Middag\Moodle\Runtime\Kernel;
use Middag\WordPress\Runtime\WpKernel;
use PhpToken;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Reads the closed tables of DEMO-002 ("The tables are closed") for one shell
 * and compares them with the PHP files of its folder. Every check returns a
 * list of problems, so the same code runs over `shells/<target>/` and over the
 * fixture shells of Fixtures/Shell.
 */
final class ShellTable
{
    /** Folder name => namespace segment and table title of each target. */
    public const array TARGETS = ['standalone' => 'Standalone', 'moodle' => 'Moodle', 'wordpress' => 'WordPress'];

    private const string SHELL_NAMESPACE = 'Middag\Demo\Helpdesk\Shell\\';

    /** The base kernels of the host adapters a plugin Kernel extends. */
    private const array HOST_KERNELS = [Kernel::class, WpKernel::class];

    /**
     * @return array<string, array{kind: string, reason: string, calls: string, shipped: string}> class => row
     */
    public static function classRows(string $record, string $target): array
    {
        $rows = [];

        foreach (self::rows(self::section($record, '### ' . self::TARGETS[$target] . ' shell')) as $cells) {
            if (preg_match('/^`([^`]+)`$/', $cells[0], $class) === 1 && str_contains($class[1], '\\')) {
                $rows[$class[1]] = ['kind' => $cells[1] ?? '', 'reason' => $cells[2] ?? '', 'calls' => $cells[3] ?? '', 'shipped' => $cells[4] ?? ''];
            }
        }

        return $rows;
    }

    /**
     * @return array<string, array{reason: string, calls: string, shipped: string}> path relative to the shell folder => row
     */
    public static function fileRows(string $record, string $target): array
    {
        $rows = [];

        foreach (self::rows(self::section($record, '### ' . self::TARGETS[$target] . ' host files without a class')) as $cells) {
            preg_match_all('/`([^`]+)`/', $cells[0], $paths);
            foreach ($paths[1] as $path) {
                $path = str_starts_with($path, 'shells/' . $target . '/') ? substr($path, \strlen('shells/' . $target . '/')) : $path;
                $rows[$path] = ['reason' => $cells[1] ?? '', 'calls' => $cells[2] ?? '', 'shipped' => $cells[3] ?? ''];
            }
        }

        return $rows;
    }

    /**
     * @return list<string> problems: a declared class without a row
     */
    public static function classesWithoutRow(string $shell, string $record, string $target): array
    {
        $rows = self::classRows($record, $target);

        return array_values(array_map(
            static fn (string $class): string => $class . ' has no row in the ' . self::TARGETS[$target] . ' table',
            array_filter(array_keys(self::declaredClasses($shell)), static fn (string $class): bool => !isset($rows[$class])),
        ));
    }

    /**
     * @return list<string> problems: a row without its class
     */
    public static function rowsWithoutClass(string $shell, string $record, string $target): array
    {
        $declared = self::declaredClasses($shell);

        return array_values(array_map(
            static fn (string $class): string => 'the row ' . $class . ' has no class',
            array_filter(array_keys(self::classRows($record, $target)), static fn (string $class): bool => !isset($declared[$class])),
        ));
    }

    /**
     * @return list<string> problems: a row with an empty reason, a reason that repeats the class name, no "Calls" or no "Shipped"
     */
    public static function invalidRows(string $record, string $target): array
    {
        $problems = [];
        $rows = [...self::classRows($record, $target), ...self::fileRows($record, $target)];

        foreach ($rows as $name => $row) {
            $short = substr($name, (int) strrpos('\\' . $name, '\\'));
            $reason = trim(str_replace('`', '', $row['reason']));

            if ($reason === '' || strcasecmp(rtrim($reason, '.'), $short) === 0 || strcasecmp(rtrim($reason, '.'), $name) === 0) {
                $problems[] = $name . ' has no valid host reason';
            }

            if (trim($row['calls']) === '') {
                $problems[] = $name . ' has no "Calls"';
            }

            if (!\in_array(trim($row['shipped']), ['yes', 'no'], true)) {
                $problems[] = $name . ' has no "Shipped" yes or no';
            }
        }

        return $problems;
    }

    /**
     * @return list<string> problems: a class-less PHP file without a row, or a file row whose PHP file is missing
     */
    public static function classlessFilesNotListed(string $shell, string $record, string $target): array
    {
        $rows = self::fileRows($record, $target);
        $problems = [];
        $classless = [];

        foreach (self::phpFiles($shell) as $relative => $path) {
            if (self::symbols($path) === []) {
                $classless[$relative] = true;
                if (!isset($rows[$relative])) {
                    $problems[] = $relative . ' declares no class and has no row';
                }
            }
        }

        foreach (array_keys($rows) as $relative) {
            if (str_ends_with($relative, '.php') && !isset($classless[$relative])) {
                $problems[] = 'the file row ' . $relative . ' has no class-less PHP file';
            }
        }

        return $problems;
    }

    /**
     * @return list<string> problems: a class whose namespace is not the shell namespace of its folder
     */
    public static function foreignNamespaces(string $shell, string $target): array
    {
        $problems = [];
        $own = self::SHELL_NAMESPACE . self::TARGETS[$target];

        foreach (self::declaredClasses($shell) as $class => $relative) {
            foreach (self::TARGETS as $folder => $segment) {
                if ($folder !== $target && str_starts_with($class, self::SHELL_NAMESPACE . $segment . '\\')) {
                    $problems[] = $class . ' sits in shells/' . $target . ' under the namespace of ' . $folder;
                }
            }

            if (str_starts_with($relative, 'src/')) {
                $expected = rtrim($own . '\\' . str_replace('/', '\\', \dirname(substr($relative, 4))), '\.');
                $namespace = substr($class, 0, (int) strrpos($class, '\\'));
                if ($namespace !== $expected) {
                    $problems[] = $class . ' in ' . $relative . ' is not under ' . $expected;
                }
            }
        }

        return array_values(array_unique($problems));
    }

    /**
     * @return list<string> problems: an anonymous class
     */
    public static function anonymousClasses(string $shell): array
    {
        $problems = [];

        foreach (self::phpFiles($shell) as $relative => $path) {
            $tokens = array_values(array_filter(PhpToken::tokenize((string) file_get_contents($path)), static fn (PhpToken $t): bool => !$t->is([T_WHITESPACE, T_COMMENT, T_DOC_COMMENT])));
            foreach ($tokens as $i => $token) {
                if ($token->is(T_NEW) && isset($tokens[$i + 1]) && ($tokens[$i + 1]->is(T_CLASS) || ($tokens[$i + 1]->is(T_ATTRIBUTE) && self::attributeThenClass($tokens, $i + 1)))) {
                    $problems[] = $relative . ' declares an anonymous class';
                }
            }
        }

        return $problems;
    }

    /**
     * @return list<string> the modules of the shell, by class name
     */
    public static function modules(string $shell): array
    {
        $modules = [];

        foreach (self::declaredClasses($shell) as $class => $relative) {
            if (preg_match('/\bclass \w+ extends (\\\?[\w\\\]*AbstractModule)\b/', (string) file_get_contents($shell . '/' . $relative)) === 1) {
                $modules[] = $class;
            }
        }

        return $modules;
    }

    /**
     * @return list<string> the plugin kernels of the shell: classes that extend the base kernel of a host adapter
     */
    public static function pluginKernels(string $shell): array
    {
        $kernels = [];

        foreach (self::declaredClasses($shell) as $class => $relative) {
            if (array_intersect(PhpFacts::of($shell . '/' . $relative)->extends, self::HOST_KERNELS) !== []) {
                $kernels[] = $class;
            }
        }

        return $kernels;
    }

    /**
     * @return list<array{callback: string, file: string, kind: string, reaches: string}> the rows of the host callbacks table of a target
     */
    public static function callbackRows(string $record, string $target): array
    {
        return array_map(
            static fn (array $cells): array => ['callback' => $cells[0], 'file' => $cells[1] ?? '', 'kind' => $cells[2] ?? '', 'reaches' => $cells[3] ?? ''],
            self::rows(self::section($record, '### ' . self::TARGETS[$target] . ' host callbacks')),
        );
    }

    /**
     * @return list<string> problems: a callback row whose kind is not "user" or "system"
     */
    public static function invalidCallbackKinds(string $record, string $target): array
    {
        $problems = [];

        foreach (self::callbackRows($record, $target) as $row) {
            if (!\in_array($row['kind'], ['user', 'system'], true)) {
                $problems[] = $row['callback'] . ' has the kind "' . $row['kind'] . '", not "user" or "system"';
            }
        }

        return $problems;
    }

    /**
     * The host callbacks the shell's code declares or registers that are not
     * a row of its callbacks table: a function declared outside a class (a
     * Moodle lib.php or db/upgrade.php callback), a Moodle task or privacy
     * class, a WordPress hook added with add_action(), add_filter() or
     * add_shortcode(), the activation and deactivation hooks and
     * uninstall.php.
     *
     * @return list<string> problems
     */
    public static function unlistedCallbacks(string $shell, string $record, string $target): array
    {
        $rows = self::callbackRows($record, $target);
        $callbacks = implode("\n", array_column($rows, 'callback'));
        $files = implode("\n", array_column($rows, 'file'));
        $problems = [];

        foreach (self::phpFiles($shell) as $relative => $path) {
            $contents = (string) file_get_contents($path);

            foreach (self::functions($path) as $function) {
                if (!str_contains($callbacks, '`' . $function . '()`')) {
                    $problems[] = $relative . ': the callback ' . $function . '() has no row';
                }
            }

            if (preg_match('#^classes/(task|privacy)/#', $relative) === 1) {
                $listed = str_contains($callbacks, basename($relative, '.php') . '::') || str_contains($files, '`' . $relative . '`');
                if (!$listed) {
                    $problems[] = $relative . ': the host class has no callback row';
                }
            }

            preg_match_all("/\\badd_(?:action|filter|shortcode)\\(\\s*'([^']+)'/", $contents, $hooks);
            foreach ($hooks[1] as $hook) {
                if (!str_contains($callbacks, '`' . $hook . '`')) {
                    $problems[] = $relative . ': the hook ' . $hook . ' has no row';
                }
            }

            foreach (['activation', 'deactivation'] as $lifecycle) {
                if (str_contains($contents, 'register_' . $lifecycle . '_hook(') && !\in_array($lifecycle, array_column($rows, 'callback'), true)) {
                    $problems[] = $relative . ': the ' . $lifecycle . ' hook has no row';
                }
            }

            if ($relative === 'uninstall.php' && !\in_array('uninstall', array_column($rows, 'callback'), true)) {
                $problems[] = $relative . ': the uninstall callback has no row';
            }
        }

        return $problems;
    }

    /**
     * @return array<string, string> fully qualified class => path relative to the shell folder
     */
    public static function declaredClasses(string $shell): array
    {
        $classes = [];

        foreach (self::phpFiles($shell) as $relative => $path) {
            foreach (self::symbols($path) as $class) {
                $classes[$class] = $relative;
            }
        }

        ksort($classes);

        return $classes;
    }

    /**
     * @return array<string, string> path relative to the shell folder => absolute path, for every PHP file
     */
    public static function phpFiles(string $shell): array
    {
        $files = [];

        if (!is_dir($shell)) {
            return [];
        }

        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($shell, FilesystemIterator::SKIP_DOTS));

        foreach ($iterator as $file) {
            if (!$file instanceof SplFileInfo || !$file->isFile()) {
                continue;
            }

            $relative = substr($file->getPathname(), \strlen($shell) + 1);
            if (preg_match('#^(vendor|var|node_modules|tests)/#', $relative) === 1 || str_ends_with($relative, '.md')) {
                continue;
            }

            $head = (string) file_get_contents($file->getPathname(), false, null, 0, 64);
            if ($file->getExtension() === 'php' || ($file->getExtension() === '' && str_starts_with($head, '#!') && str_contains($head, '<?php'))) {
                $files[$relative] = $file->getPathname();
            }
        }

        ksort($files);

        return $files;
    }

    /**
     * @return list<string> the classes, interfaces, traits and enums the file declares
     */
    private static function symbols(string $path): array
    {
        $tokens = array_values(array_filter(PhpToken::tokenize((string) file_get_contents($path)), static fn (PhpToken $t): bool => !$t->is([T_WHITESPACE, T_COMMENT, T_DOC_COMMENT])));
        $namespace = '';
        $symbols = [];

        foreach ($tokens as $i => $token) {
            if ($token->is(T_NAMESPACE) && isset($tokens[$i + 1]) && $tokens[$i + 1]->is([T_NAME_QUALIFIED, T_STRING])) {
                $namespace = $tokens[$i + 1]->text;
            }

            $previous = $tokens[$i - 1] ?? null;
            if ($token->is([T_CLASS, T_INTERFACE, T_TRAIT, T_ENUM]) && isset($tokens[$i + 1]) && $tokens[$i + 1]->is(T_STRING) && ($previous === null || !$previous->is([T_DOUBLE_COLON, T_NEW]))) {
                $symbols[] = ltrim($namespace . '\\' . $tokens[$i + 1]->text, '\\');
            }
        }

        return $symbols;
    }

    /**
     * @return list<string> the functions the file declares outside a class
     */
    private static function functions(string $path): array
    {
        $tokens = array_values(array_filter(PhpToken::tokenize((string) file_get_contents($path)), static fn (PhpToken $t): bool => !$t->is([T_WHITESPACE, T_COMMENT, T_DOC_COMMENT])));
        $functions = [];
        $depth = 0;

        foreach ($tokens as $i => $token) {
            if ($token->text === '{' || $token->is([T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES])) {
                ++$depth;
            } elseif ($token->text === '}') {
                --$depth;
            } elseif ($depth === 0 && $token->is(T_FUNCTION) && isset($tokens[$i + 1]) && $tokens[$i + 1]->is(T_STRING)) {
                $functions[] = $tokens[$i + 1]->text;
            }
        }

        return $functions;
    }

    /**
     * @param list<PhpToken> $tokens
     */
    private static function attributeThenClass(array $tokens, int $index): bool
    {
        $depth = 0;

        for ($i = $index; isset($tokens[$i]); ++$i) {
            if ($tokens[$i]->is(T_ATTRIBUTE) || $tokens[$i]->text === '[') {
                ++$depth;
            } elseif ($tokens[$i]->text === ']') {
                --$depth;
                if ($depth === 0) {
                    return isset($tokens[$i + 1]) && ($tokens[$i + 1]->is(T_CLASS) || $tokens[$i + 1]->is(T_ATTRIBUTE) && self::attributeThenClass($tokens, $i + 1));
                }
            }
        }

        return false;
    }

    private static function section(string $record, string $title): string
    {
        $start = strpos($record, $title . "\n");

        if ($start === false) {
            return '';
        }

        $end = strpos($record, "\n### ", $start + \strlen($title));

        return substr($record, $start, $end === false ? null : $end - $start);
    }

    /**
     * @return list<list<string>> the cells of every body row of the markdown tables of a section
     */
    private static function rows(string $section): array
    {
        $rows = [];

        foreach (explode("\n", $section) as $line) {
            if (!str_starts_with($line, '| ') || preg_match('/^\|[-| ]+\|$/', $line) === 1) {
                continue;
            }

            $cells = array_map(trim(...), explode(' | ', trim(substr($line, 1, -1))));
            if (\in_array($cells[0], ['Class', 'File', 'Callback'], true)) {
                continue;
            }

            $rows[] = $cells;
        }

        return $rows;
    }
}
