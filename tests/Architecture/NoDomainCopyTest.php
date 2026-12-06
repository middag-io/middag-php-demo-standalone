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
use PhpToken;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * The repository holds one source of the domain (DEMO-001, "Loading the domain
 * without a copy"): no shell file is a copy of a domain file, byte for byte or
 * once namespace, `use` lines, comments and whitespace are removed; no shell
 * class takes the short name of a domain class; no `shells/<target>/domain`
 * directory and no symlink into `domain/` exist.
 *
 * @internal
 */
#[CoversNothing]
final class NoDomainCopyTest extends TestCase
{
    #[Test]
    public function noShellFileHasTheHashOfADomainFile(): void
    {
        $domain = [];
        foreach ($this->files($this->root() . '/domain') as $path) {
            $domain[hash_file('sha256', $path)] = $path;
        }

        self::assertSame([], $this->copies($this->files($this->root() . '/shells'), $domain, static fn (string $path): string => (string) hash_file('sha256', $path)));
    }

    #[Test]
    public function noShellFileHasTheTokenStreamOfADomainFile(): void
    {
        $domain = [];
        foreach ($this->files($this->root() . '/domain', 'php') as $path) {
            $domain[self::tokenStream($path)] = $path;
        }

        self::assertSame([], $this->copies($this->files($this->root() . '/shells', 'php'), $domain, self::tokenStream(...)));
    }

    #[Test]
    public function noShellClassHasTheShortNameOfADomainClass(): void
    {
        $domain = $this->shortNames($this->root() . '/domain');
        $shells = $this->shortNames($this->root() . '/shells');

        self::assertNotSame([], $domain);
        self::assertSame([], array_values(array_intersect($shells, $domain)));
    }

    #[Test]
    public function noShellHoldsADomainDirectoryOrASymlinkIntoTheDomain(): void
    {
        $found = [];
        $root = $this->root();

        foreach (glob($root . '/shells/*', GLOB_ONLYDIR) ?: [] as $shell) {
            if (file_exists($shell . '/domain') || is_link($shell . '/domain')) {
                $found[] = $shell . '/domain';
            }
        }

        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/shells', FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
        foreach ($iterator as $file) {
            if ($file instanceof SplFileInfo && $file->isLink()) {
                $found[] = $file->getPathname() . ' -> ' . $file->getLinkTarget();
            }
        }

        self::assertSame([], $found);
    }

    /**
     * The token stream of a PHP file without its namespace, its `use` imports,
     * its comments and its whitespace.
     */
    public static function tokenStream(string $path): string
    {
        $stream = [];
        $skip = false;
        $depth = 0;

        foreach (PhpToken::tokenize((string) file_get_contents($path)) as $token) {
            if ($token->is([T_WHITESPACE, T_COMMENT, T_DOC_COMMENT, T_OPEN_TAG])) {
                continue;
            }

            if ($depth === 0 && $token->is([T_NAMESPACE, T_USE])) {
                $skip = true;
            }

            if ($skip) {
                $skip = $token->text !== ';';

                continue;
            }

            if ($token->text === '{' || $token->is([T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES])) {
                ++$depth;
            } elseif ($token->text === '}') {
                --$depth;
            }

            $stream[] = $token->text;
        }

        return implode(' ', $stream);
    }

    /**
     * @param list<string>             $candidates
     * @param array<string, string>    $domain      fingerprint => domain path
     * @param callable(string): string $fingerprint
     *
     * @return list<string>
     */
    private function copies(array $candidates, array $domain, callable $fingerprint): array
    {
        $copies = [];

        foreach ($candidates as $path) {
            $key = $fingerprint($path);
            if (isset($domain[$key])) {
                $copies[] = $path . ' copies ' . $domain[$key];
            }
        }

        return $copies;
    }

    /**
     * @return list<string>
     */
    private function shortNames(string $directory): array
    {
        $names = [];

        foreach ($this->files($directory, 'php') as $path) {
            if (preg_match_all('/^(?:final |abstract |readonly )*(?:class|interface|trait|enum) (\w+)/m', (string) file_get_contents($path), $matches) > 0) {
                $names = [...$names, ...$matches[1]];
            }
        }

        return array_values(array_unique($names));
    }

    /**
     * @return list<string>
     */
    private function files(string $directory, ?string $extension = null): array
    {
        $files = [];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS));

        foreach ($iterator as $file) {
            if ($file instanceof SplFileInfo && $file->isFile() && preg_match('#/(vendor|var|node_modules)/#', substr($file->getPathname(), \strlen($this->root()))) !== 1 && ($extension === null || $file->getExtension() === $extension)) {
                $files[] = $file->getPathname();
            }
        }

        sort($files);

        return $files;
    }

    private function root(): string
    {
        return \dirname(__DIR__, 2);
    }
}
