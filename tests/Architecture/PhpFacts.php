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
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * The facts of one PHP file that the boundary tests read, from its tokens:
 * the class names it references (resolved against its namespace and imports),
 * the functions it calls, its string literals, its attributes with their
 * string arguments and the interfaces its classes implement.
 */
final readonly class PhpFacts
{
    /**
     * @param list<string>                                                     $names       fully qualified class names referenced
     * @param list<string>                                                     $calls       functions called, lower-cased, without a leading backslash
     * @param list<string>                                                     $strings     string literal values
     * @param list<array{name: string, strings: list<string>, source: string}> $attributes  attributes, fully qualified, with their string arguments and source
     * @param list<string>                                                     $implements  fully qualified interfaces implemented
     * @param list<array{class: string, method: string, static: bool}>         $methodCalls method calls with a named receiver class (static) or none
     * @param list<string>                                                     $extends     fully qualified classes extended
     * @param list<string>                                                     $constructs  require, include, exit and the superglobals ($_ENV...) used
     */
    private function __construct(
        public array $names,
        public array $calls,
        public array $strings,
        public array $attributes,
        public array $implements,
        public array $methodCalls,
        public array $extends,
        public array $constructs,
    ) {}

    /**
     * @return array<string, string> path relative to the folder => absolute path, for every PHP file of the folders that exist
     */
    public static function phpFiles(string ...$folders): array
    {
        $files = [];

        foreach ($folders as $folder) {
            if (!is_dir($folder)) {
                continue;
            }

            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS)) as $file) {
                if (!$file instanceof SplFileInfo || !$file->isFile() || $file->getExtension() !== 'php') {
                    continue;
                }

                $relative = substr($file->getPathname(), \strlen($folder) + 1);
                if (preg_match('#(^|/)(vendor|var|node_modules)/#', $relative) !== 1) {
                    $files[basename($folder) . '/' . $relative] = $file->getPathname();
                }
            }
        }

        ksort($files);

        return $files;
    }

    public static function of(string $path): self
    {
        $tokens = array_values(array_filter(PhpToken::tokenize((string) file_get_contents($path)), static fn (PhpToken $t): bool => !$t->isIgnorable()));
        $namespace = '';
        $uses = [];
        $names = [];
        $calls = [];
        $strings = [];
        $attributes = [];
        $implements = [];
        $methodCalls = [];
        $extends = [];
        $constructs = [];
        $functionUses = [];
        $depth = 0;
        $skipUntil = -1;

        foreach ($tokens as $i => $token) {
            if ($i <= $skipUntil) {
                continue;
            }

            $previous = $tokens[$i - 1] ?? null;
            $next = $tokens[$i + 1] ?? null;

            if ($token->is(T_NAMESPACE) && $next !== null && $next->is([T_NAME_QUALIFIED, T_STRING])) {
                $namespace = $next->text;
                $skipUntil = $i + 1;

                continue;
            }

            if ($token->text === '{') {
                ++$depth;
            } elseif ($token->text === '}') {
                --$depth;
            }

            // Top-level imports: use A\B [as C], {...} groups are expanded.
            if ($token->is(T_USE) && $depth === 0) {
                foreach (self::imports($tokens, $i) as $alias => $name) {
                    $uses[$alias] = $name;
                    $names[] = $name;
                }
                foreach (self::imports($tokens, $i, 'function') as $alias => $name) {
                    $functionUses[strtolower($alias)] = $name;
                }
                $skipUntil = self::statementEnd($tokens, $i);

                continue;
            }

            if ($token->is([T_REQUIRE, T_REQUIRE_ONCE])) {
                $constructs[] = 'require';
            } elseif ($token->is([T_INCLUDE, T_INCLUDE_ONCE])) {
                $constructs[] = 'include';
            } elseif ($token->is(T_EXIT)) {
                $constructs[] = 'exit';
            } elseif ($token->is(T_EVAL)) {
                $constructs[] = 'eval';
            } elseif ($token->is(T_VARIABLE) && preg_match('/^\$(_ENV|_SERVER|_GET|_POST|_COOKIE|_REQUEST|_FILES|_SESSION|GLOBALS)$/', $token->text) === 1) {
                $constructs[] = $token->text;
            }

            if ($token->is(T_EXTENDS)) {
                for ($j = $i + 1; isset($tokens[$j]) && !\in_array($tokens[$j]->text, ['{', ';'], true) && !$tokens[$j]->is(T_IMPLEMENTS); ++$j) {
                    if ($tokens[$j]->is([T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED])) {
                        $extends[] = self::resolve($tokens[$j]->text, $namespace, $uses);
                    }
                }
            }

            if ($token->is(T_CONSTANT_ENCAPSED_STRING)) {
                $strings[] = stripcslashes(substr($token->text, 1, -1));
            } elseif ($token->is(T_ENCAPSED_AND_WHITESPACE)) {
                $strings[] = $token->text;
            }

            if ($token->is(T_ATTRIBUTE)) {
                array_push($attributes, ...self::attribute($tokens, $i, $namespace, $uses));
                foreach ($attributes as $attribute) {
                    $names[] = $attribute['name'];
                }
                for ($level = 0, $skipUntil = $i; isset($tokens[$skipUntil]); ++$skipUntil) {
                    if ($tokens[$skipUntil]->is(T_ATTRIBUTE) || $tokens[$skipUntil]->text === '[') {
                        ++$level;
                    } elseif ($tokens[$skipUntil]->text === ']' && --$level === 0) {
                        break;
                    }
                }
            }

            if ($token->is(T_IMPLEMENTS)) {
                for ($j = $i + 1; isset($tokens[$j]) && $tokens[$j]->text !== '{'; ++$j) {
                    if ($tokens[$j]->is([T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED])) {
                        $implements[] = self::resolve($tokens[$j]->text, $namespace, $uses);
                    }
                }
            }

            if (!$token->is([T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED])) {
                continue;
            }

            $afterObject = $previous !== null && $previous->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON]);

            if ($afterObject) {
                if ($next?->text === '(') {
                    $receiver = $tokens[$i - 2] ?? null;
                    $static = $previous->is(T_DOUBLE_COLON) && $receiver !== null && $receiver->is([T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED]) && !\in_array(strtolower($receiver->text), ['self', 'static', 'parent'], true);
                    $methodCalls[] = ['class' => $static ? self::resolve($receiver->text, $namespace, $uses) : '', 'method' => $token->text, 'static' => $static];
                }

                continue;
            }

            if ($previous !== null && $previous->is([T_FUNCTION, T_CONST, T_CLASS, T_INTERFACE, T_TRAIT, T_ENUM, T_GOTO])) {
                continue; // a declaration
            }

            if ($next?->text === ':' && \in_array($previous?->text, ['(', ','], true)) {
                continue; // a named argument label
            }

            if ($next?->text === '(' && !$previous?->is(T_NEW)) {
                $called = strtolower(ltrim($token->text, '\\'));
                $calls[] = $token->is(T_STRING) && isset($functionUses[$called]) ? strtolower($functionUses[$called]) : $called;

                continue;
            }

            $isName = !$token->is(T_STRING)
                || $next?->is(T_DOUBLE_COLON)
                || $next?->is([T_VARIABLE, T_ELLIPSIS])
                || ($previous !== null && $previous->is([T_NEW, T_INSTANCEOF, T_EXTENDS, T_IMPLEMENTS]))
                || \in_array($previous?->text, ['|', '?', ','], true) && $next?->is(T_VARIABLE);

            if ($isName && !\in_array(strtolower($token->text), ['self', 'static', 'parent', 'array', 'string', 'int', 'float', 'bool', 'mixed', 'void', 'never', 'iterable', 'object', 'callable', 'null', 'true', 'false'], true)) {
                $names[] = self::resolve($token->text, $namespace, $uses);
            }
        }

        return new self(
            array_values(array_unique($names)),
            array_values(array_unique($calls)),
            $strings,
            $attributes,
            array_values(array_unique($implements)),
            $methodCalls,
            array_values(array_unique($extends)),
            array_values(array_unique($constructs)),
        );
    }

    public static function shortName(string $class): string
    {
        $position = strrpos($class, '\\');

        return $position === false ? $class : substr($class, $position + 1);
    }

    /**
     * @param list<PhpToken> $tokens
     */
    private static function statementEnd(array $tokens, int $index): int
    {
        while (isset($tokens[$index]) && $tokens[$index]->text !== ';') {
            ++$index;
        }

        return $index;
    }

    /**
     * @param list<PhpToken> $tokens
     *
     * @return array<string, string> alias => fully qualified name
     */
    private static function imports(array $tokens, int $index, ?string $wanted = null): array
    {
        $imports = [];
        $prefix = '';
        $current = '';
        $alias = null;
        $kind = null;

        for ($j = $index + 1; isset($tokens[$j]) && $tokens[$j]->text !== ';'; ++$j) {
            $token = $tokens[$j];

            if ($token->is([T_FUNCTION, T_CONST]) && $current === '') {
                $kind = strtolower($token->text);

                continue;
            }

            if ($token->is([T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED])) {
                if ($tokens[$j - 1]->is(T_AS)) {
                    $alias = $token->text;
                } else {
                    $current .= ltrim($token->text, '\\');
                }
            } elseif ($token->text === '{') {
                $prefix = rtrim($current, '\\') . '\\';
                $current = '';
            } elseif ($token->text === ',' || $token->text === '}') {
                if ($current !== '' && $kind === $wanted) {
                    $imports[$alias ?? self::shortName($current)] = $prefix . $current;
                }
                $current = '';
                $alias = null;
            } elseif ($token->is(T_NS_SEPARATOR)) {
                $current .= '\\';
            }
        }

        if ($current !== '' && $kind === $wanted) {
            $imports[$alias ?? self::shortName($current)] = $prefix . $current;
        }

        return $imports;
    }

    /**
     * @param list<PhpToken>        $tokens
     * @param array<string, string> $uses
     *
     * @return list<array{name: string, strings: list<string>, source: string}>
     */
    private static function attribute(array $tokens, int $index, string $namespace, array $uses): array
    {
        $attributes = [];
        $depth = 0;
        $current = null;

        for ($j = $index; isset($tokens[$j]); ++$j) {
            $token = $tokens[$j];

            if ($current !== null && $depth >= 2) {
                $current['source'] .= $token->text;
            }

            if ($token->is(T_ATTRIBUTE) || $token->text === '[' || $token->text === '(') {
                ++$depth;
            } elseif ($token->text === ']' || $token->text === ')') {
                --$depth;
                if ($depth === 0) {
                    if ($current !== null) {
                        $attributes[] = $current;
                    }

                    return $attributes;
                }
            } elseif ($depth === 1 && $token->is([T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED])) {
                if ($current !== null) {
                    $attributes[] = $current;
                }
                $current = ['name' => self::resolve($token->text, $namespace, $uses), 'strings' => [], 'source' => ''];

                continue;
            } elseif ($token->is(T_CONSTANT_ENCAPSED_STRING) && $current !== null) {
                $current['strings'][] = stripcslashes(substr($token->text, 1, -1));
            }
        }

        return $attributes;
    }

    /**
     * @param array<string, string> $uses
     */
    private static function resolve(string $name, string $namespace, array $uses): string
    {
        if (str_starts_with($name, '\\')) {
            return substr($name, 1);
        }

        if (str_starts_with($name, 'namespace\\')) {
            return ltrim($namespace . '\\' . substr($name, 10), '\\');
        }

        $first = explode('\\', $name, 2);
        if (isset($uses[$first[0]])) {
            return $uses[$first[0]] . (isset($first[1]) ? '\\' . $first[1] : '');
        }

        return ltrim($namespace . '\\' . $name, '\\');
    }
}
