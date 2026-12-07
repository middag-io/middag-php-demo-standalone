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

namespace Middag\Demo\Helpdesk\Tests\Coverage;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;

/**
 * The test files of a library checkout, read once, and the ones that reference
 * a given `@api` symbol.
 *
 * A test file references a class when it imports it (`use`, with or without an
 * alias), names it fully qualified, or names it by its short name from a test
 * namespace that mirrors the class's own (`Middag\Framework\Tests\Bus` for
 * `Middag\Framework\Bus\X`). A `Class::method` symbol is referenced when the
 * file references the class and calls the method (`->method(`, `::method(`,
 * `?->method(`) or names it in a string (`'method'`, as a data provider or a
 * reflection call does).
 *
 * The match is textual: it says that a test names the symbol, not that the test
 * asserts its behaviour. bin/coverage-gaps.php lists the files so a reader can
 * judge.
 */
final class LibraryTestIndex
{
    /** @var array<string, array{namespace: string, imports: array<string, string>, code: string}> relative path => facts */
    private array $files = [];

    /**
     * @param string $checkout      the library checkout, with its `tests/` directory
     * @param string $rootNamespace the library's root namespace, such as `Middag\Framework\`
     */
    public function __construct(string $checkout, private readonly string $rootNamespace)
    {
        $testsDir = rtrim($checkout, '/') . '/tests';

        if (!is_dir($testsDir)) {
            throw new RuntimeException(\sprintf('%s has no tests/ directory: give a git checkout of the library, not the installed package.', $checkout));
        }

        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($testsDir, RecursiveDirectoryIterator::SKIP_DOTS));

        /** @var SplFileInfo $file */
        foreach ($files as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $code = (string) file_get_contents($file->getPathname());
            $relative = substr($file->getPathname(), \strlen(rtrim($checkout, '/')) + 1);
            $this->files[$relative] = ['namespace' => $this->namespaceOf($code), 'imports' => $this->importsOf($code), 'code' => $code];
        }

        ksort($this->files);
    }

    public function fileCount(): int
    {
        return \count($this->files);
    }

    /**
     * @return list<string> the test files, relative to the checkout, that reference the symbol
     */
    public function filesReferencing(string $symbol): array
    {
        [$class, $method] = str_contains($symbol, '::') ? explode('::', $symbol, 2) : [$symbol, null];
        $class = ltrim($class, '\\');
        $matches = [];

        foreach ($this->files as $path => $facts) {
            $names = $this->namesFor($class, $facts);

            if ($names === [] || !$this->mentionsAny($facts['code'], $names)) {
                continue;
            }

            if ($method !== null && !$this->callsMethod($facts['code'], $method)) {
                continue;
            }

            $matches[] = $path;
        }

        return $matches;
    }

    /**
     * The names under which the file can refer to the class: the fully qualified
     * name, the alias or short name of an import, and the short name from a test
     * namespace that mirrors the class's namespace.
     *
     * @param array{namespace: string, imports: array<string, string>, code: string} $facts
     *
     * @return list<string>
     */
    private function namesFor(string $class, array $facts): array
    {
        $names = [];

        if (str_contains($facts['code'], $class)) {
            $names[] = $class;
        }

        foreach ($facts['imports'] as $alias => $imported) {
            if (strcasecmp($imported, $class) === 0) {
                $names[] = $alias;
            }
        }

        $short = substr($class, (int) strrpos($class, '\\') + 1);
        $classNamespace = substr($class, 0, (int) strrpos($class, '\\'));

        if ($facts['namespace'] !== '' && $this->mirrors($facts['namespace'], $classNamespace)) {
            $names[] = $short;
        }

        return array_values(array_unique($names));
    }

    /**
     * `Middag\Framework\Tests\Bus` mirrors `Middag\Framework\Bus`; a file in the
     * class's own namespace mirrors it too.
     */
    private function mirrors(string $testNamespace, string $classNamespace): bool
    {
        if (strcasecmp($testNamespace, $classNamespace) === 0) {
            return true;
        }

        $root = rtrim($this->rootNamespace, '\\');
        $prefix = $root . '\Tests';

        if (!str_starts_with($testNamespace, $prefix)) {
            return false;
        }

        $mirrored = $root . substr($testNamespace, \strlen($prefix));

        return strcasecmp($mirrored, $classNamespace) === 0;
    }

    /**
     * @param list<string> $names
     */
    private function mentionsAny(string $code, array $names): bool
    {
        foreach ($names as $name) {
            if (preg_match('/(?<![\w\\\])\\\?' . preg_quote($name, '/') . '(?![\w\\\])/', $code) === 1) {
                return true;
            }
        }

        return false;
    }

    private function callsMethod(string $code, string $method): bool
    {
        $quoted = preg_quote($method, '/');

        return preg_match('/(?:->|\?->|::)' . $quoted . '\s*\(|([\'"])' . $quoted . '\1/', $code) === 1;
    }

    private function namespaceOf(string $code): string
    {
        return preg_match('/^\s*namespace\s+([\w\\\]+)\s*;/m', $code, $match) === 1 ? $match[1] : '';
    }

    /**
     * @return array<string, string> alias or short name => imported FQCN
     */
    private function importsOf(string $code): array
    {
        $imports = [];

        if (preg_match_all('/^\s*use\s+(?!function\b|const\b)([\w\\\]+)(?:\s+as\s+(\w+))?\s*;/mi', $code, $matches, PREG_SET_ORDER) === false) {
            return [];
        }

        foreach ($matches as $match) {
            $fqcn = ltrim($match[1], '\\');
            $alias = ($match[2] ?? '') !== '' ? $match[2] : substr($fqcn, (int) strrpos($fqcn, '\\') + 1);
            $imports[$alias] = $fqcn;
        }

        return $imports;
    }
}
