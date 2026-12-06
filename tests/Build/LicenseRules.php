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

namespace Middag\Demo\Helpdesk\Tests\Build;

/**
 * The license rules of DEMO-003, as pure functions over a path and its
 * contents, so the test reads the tracked tree and its fixtures the same way.
 *
 * Header format, the same in every language: two line comments at the top of
 * the file, the SPDX license identifier (the id of the folder) and the SPDX
 * file copyright text ("2026 MIDDAG"), placed after the shebang and, in PHP,
 * right after `<?php`, before `declare(strict_types=1)` and before the
 * docblock. Shell scripts use `#` instead of `//`. The header of this file
 * is an example. A UTF-8 byte order mark is ignored, the comment marker may
 * be indented, and a header line may also be a one-line block comment
 * (`/* ... *\/`). A compound expression
 * (OR, AND, WITH) is refused on purpose: each folder has one license.
 *
 * @internal
 */
final class LicenseRules
{
    /** The colon is escaped so this file holds one identifier line only: its own header. */
    public const string ID_TAG = "SPDX-License-Identifier\x3A";

    public const string COPYRIGHT_TAG = 'SPDX-FileCopyrightText:';

    private const string BOM = "\xEF\xBB\xBF";

    /** Covered extensions; a file with no extension is covered when it starts with `#!`. */
    private const array EXTENSIONS = ['php', 'ts', 'tsx', 'mts', 'cts', 'js', 'jsx', 'mjs', 'cjs', 'sh'];

    /** Identifiers refused anywhere in the tree. */
    private const string REFUSED = '/^(GPL-2\.0-only|GPL-3\.0-only|GPL-2\.0|GPL-3\.0|AGPL-.*)$|\s(OR|AND|WITH)\s/';

    /**
     * The SPDX id a path must carry: the license of its folder.
     */
    public static function expectedId(string $path): string
    {
        return match (true) {
            str_starts_with($path, 'shells/moodle/') => 'GPL-3.0-or-later',
            str_starts_with($path, 'shells/wordpress/') => 'GPL-2.0-or-later',
            default => 'Apache-2.0',
        };
    }

    public static function isCovered(string $path, string $contents): bool
    {
        if (preg_match('#(^|/)(vendor|node_modules|var)/|^ui/dist/|\.fixture$#', $path) === 1) {
            return false;
        }

        $extension = pathinfo($path, PATHINFO_EXTENSION);

        if ($extension === '' && !str_contains(basename($path), '.')) {
            return str_starts_with($contents, '#!');
        }

        return \in_array($extension, self::EXTENSIONS, true);
    }

    /**
     * @return list<string> what is wrong with the header of one covered file; empty when it is right
     */
    public static function headerViolations(string $path, string $contents): array
    {
        $contents = self::withoutBom($contents);
        $expected = self::expectedId($path);
        $ids = preg_match_all('/' . preg_quote(self::ID_TAG, '/') . '[ \t]*(\S[^\r\n]*)/', $contents, $matches);

        if ($ids === 0) {
            return [\sprintf('%s: no SPDX license identifier; expected "%s"', $path, $expected)];
        }

        $violations = [];

        if ($ids > 1) {
            $violations[] = \sprintf('%s: %d SPDX license identifiers; expected exactly one', $path, $ids);
        }

        foreach ($matches[1] as $id) {
            $id = self::cleanId($id);

            if (preg_match(self::REFUSED, $id) === 1) {
                $violations[] = \sprintf('%s: refused or compound identifier "%s"', $path, $id);
            } elseif ($id !== $expected) {
                $violations[] = \sprintf('%s: identifier "%s" does not match its folder; expected "%s"', $path, $id, $expected);
            }
        }

        $leading = self::leadingComment($path, $contents);
        $idInLeading = preg_match_all('/^' . preg_quote(self::ID_TAG, '/') . '[ \t]+/m', $leading);
        $copyrightInLeading = preg_match_all('/^' . preg_quote(self::COPYRIGHT_TAG, '/') . '[ \t]+\S/m', $leading);

        if ($idInLeading !== 1) {
            $violations[] = \sprintf('%s: the SPDX license identifier is not in the leading comment lines', $path);
        }

        if ($copyrightInLeading < 1) {
            $violations[] = \sprintf('%s: no SPDX copyright line in the leading comment lines', $path);
        }

        return $violations;
    }

    /**
     * @return list<string> what is wrong with the `license` field of a manifest
     */
    public static function manifestViolations(string $path, string $contents): array
    {
        $manifest = json_decode(self::withoutBom($contents), true);
        $expected = self::expectedId($path);

        if (!\is_array($manifest)) {
            return [\sprintf('%s: not valid JSON', $path)];
        }

        $license = $manifest['license'] ?? null;

        if ($license !== $expected) {
            return [\sprintf('%s: license field %s does not match its folder; expected "%s"', $path, json_encode($license), $expected)];
        }

        return [];
    }

    /**
     * Every SPDX license identifier written on a header line (`//`, `#`, a
     * one-line `/* ... *\/`, ` * ` inside a block comment such as the
     * WordPress plugin header, or a bare line inside a block comment, the
     * marker indented or not), trimmed: a byte
     * order mark, a trailing space, a closing `*\/` or a CRLF line end does
     * not hide an id, and a tag with no id gives an empty string, so a caller
     * can refuse it.
     *
     * @return list<string>
     */
    public static function identifiers(string $contents): array
    {
        preg_match_all('/^[ \t]*(?:(?:\/\/|#|\/\*+|\*)[ \t]*)?' . preg_quote(self::ID_TAG, '/') . '[ \t]*([^\r\n]*)\r?$/m', self::withoutBom($contents), $matches);

        return array_values(array_map(self::cleanId(...), $matches[1]));
    }

    /**
     * What keeps the build from shipping a text for each identifier: an
     * identifier tag with no id, or an id with no `LICENSES/<id>.txt` under
     * $root.
     *
     * @param list<string> $ids
     *
     * @return list<string>
     */
    public static function missingTexts(array $ids, string $root): array
    {
        $problems = [];
        foreach (array_unique($ids) as $id) {
            if ($id === '') {
                $problems[] = 'an SPDX license identifier line names no identifier';
            } elseif (preg_match('/^[A-Za-z0-9.+-]+$/', $id) !== 1 || !is_file($root . '/LICENSES/' . $id . '.txt')) {
                $problems[] = 'no text in LICENSES/ for the identifier ' . $id;
            }
        }

        return $problems;
    }

    /**
     * The leading comment lines, with the comment marker stripped: after the
     * shebang and, in PHP, after `<?php` and blank lines. Either a first block
     * comment, or the line comments up to the first line that is neither a
     * line comment nor a blank line between two of them.
     */
    private static function leadingComment(string $path, string $contents): string
    {
        $lines = preg_split('/\R/', $contents) ?: [];

        if (isset($lines[0]) && str_starts_with($lines[0], '#!')) {
            array_shift($lines);
        }

        $isPhp = str_ends_with($path, '.php') || (isset($lines[0]) && trim($lines[0]) === '<?php');
        $marker = str_ends_with($path, '.sh') || (str_starts_with($contents, '#!') && !$isPhp && preg_match('/\A#![^\n]*\b(sh|bash)\b/', $contents) === 1) ? '#' : '//';

        if ($isPhp) {
            if (!isset($lines[0]) || trim($lines[0]) !== '<?php') {
                return '';
            }

            array_shift($lines);
        }

        $lines = self::skipBlankLines($lines);

        // A first block comment over several lines (the WordPress plugin
        // header) is the leading comment: its lines, without the `/**`, `*`
        // and `*/` markers.
        if ($lines !== [] && str_starts_with(ltrim($lines[0]), '/*') && !self::isOneLineBlockComment($lines[0])) {
            $comment = [];
            foreach ($lines as $line) {
                $comment[] = trim((string) preg_replace('#^\s*(/\*+|\*/|\*(?!/))?#', '', str_replace('*/', '', $line)));
                if (str_contains($line, '*/')) {
                    break;
                }
            }

            return implode("\n", $comment);
        }

        // Line comments (or one-line block comments), where a blank line may
        // separate a boilerplate (the Moodle one) from the SPDX lines that
        // follow it.
        $comment = [];

        foreach ($lines as $index => $line) {
            if (trim($line) === '' && self::isCommentLine($lines[$index + 1] ?? '', $marker)) {
                continue;
            }

            if (!self::isCommentLine($line, $marker)) {
                break;
            }

            $line = ltrim($line);
            $comment[] = str_starts_with($line, $marker)
                ? ltrim(substr($line, \strlen($marker)))
                : trim((string) preg_replace('#^/\*+|\*/\s*$#', '', $line));
        }

        return implode("\n", $comment);
    }

    private static function withoutBom(string $contents): string
    {
        return str_starts_with($contents, self::BOM) ? substr($contents, \strlen(self::BOM)) : $contents;
    }

    /** An identifier as written, trimmed and without the `*\/` of a one-line block comment. */
    private static function cleanId(string $id): string
    {
        return trim((string) preg_replace('#\*/\s*$#', '', trim($id)));
    }

    private static function isOneLineBlockComment(string $line): bool
    {
        return preg_match('#^\s*/\*.*\*/\s*$#', $line) === 1;
    }

    private static function isCommentLine(string $line, string $marker): bool
    {
        return str_starts_with(ltrim($line), $marker) || self::isOneLineBlockComment($line);
    }

    /**
     * @param list<string> $lines
     *
     * @return list<string>
     */
    private static function skipBlankLines(array $lines): array
    {
        while ($lines !== [] && trim($lines[0]) === '') {
            array_shift($lines);
        }

        return $lines;
    }
}
