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

namespace Middag\Demo\Build;

/**
 * The license rules of DEMO-003, as pure functions over a path and its
 * contents, so the test reads the tracked tree and its fixtures the same way.
 * bin/build-target loads this file, so it lives beside the build and not
 * under tests/: a copy of the repository without tests/ (git archive leaves
 * it out) still builds, and the license tests read the same rules.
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

    /**
     * The licenses a vendored package may declare, per target (DEMO-003,
     * "Vendored packages"): the host zips also take the GPL "or later" ids.
     * A change of a list is a change of the record.
     */
    public const array VENDOR_LICENSES = [
        'standalone' => self::PERMISSIVE_LICENSES,
        'moodle' => [...self::PERMISSIVE_LICENSES, 'GPL-3.0-or-later', 'GPL-2.0-or-later'],
        'wordpress' => [...self::PERMISSIVE_LICENSES, 'GPL-3.0-or-later', 'GPL-2.0-or-later'],
    ];

    private const string BOM = "\xEF\xBB\xBF";

    /** Covered extensions; a file with no extension is covered when it starts with `#!`. */
    private const array EXTENSIONS = ['php', 'ts', 'tsx', 'mts', 'cts', 'js', 'jsx', 'mjs', 'cjs', 'sh'];

    /**
     * `OFL-1.1` is a font license (the ui's Figtree font): it allows the font
     * to be bundled and redistributed with any software, and it is compatible
     * with the GPL distribution of the host shells, since it governs only the
     * font files and asks no license of the work that embeds them.
     */
    private const array PERMISSIVE_LICENSES = ['MIT', 'BSD-2-Clause', 'BSD-3-Clause', 'ISC', '0BSD', 'Apache-2.0', 'MPL-2.0', 'LGPL-2.1-or-later', 'LGPL-3.0-or-later', 'OFL-1.1'];

    /**
     * The ids of the lists in the vocabulary of Moodle's thirdpartylibs.xml,
     * as Moodle core's lib/thirdpartylibs.xml writes them: license and
     * licenseversion.
     */
    private const array MOODLE_LICENSES = [
        'MIT' => ['MIT', ''],
        'ISC' => ['ISC', ''],
        '0BSD' => ['0BSD', ''],
        'BSD-2-Clause' => ['BSD', '2-Clause'],
        'BSD-3-Clause' => ['BSD', '3-Clause'],
        'Apache-2.0' => ['Apache', '2.0'],
        'MPL-2.0' => ['MPL', '2.0'],
        'LGPL-2.1-or-later' => ['LGPL', '2.1+'],
        'LGPL-3.0-or-later' => ['LGPL', '3.0+'],
        'GPL-2.0-or-later' => ['GPL', '2.0+'],
        'GPL-3.0-or-later' => ['GPL', '3.0+'],
        'OFL-1.1' => ['SIL OFL', '1.1'],
    ];

    /** Deprecated SPDX ids and the id each one stands for. */
    private const array DEPRECATED_IDS = [
        'GPL-2.0' => 'GPL-2.0-only',
        'GPL-3.0' => 'GPL-3.0-only',
        'LGPL-2.1' => 'LGPL-2.1-only',
        'LGPL-3.0' => 'LGPL-3.0-only',
        'AGPL-3.0' => 'AGPL-3.0-only',
    ];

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
     * One declared SPDX id in its current form: a deprecated id becomes the
     * id it stands for (`GPL-2.0` is `GPL-2.0-only`) and `X+` becomes
     * `X-or-later`.
     */
    public static function normaliseLicense(string $id): string
    {
        $id = trim($id, " \t()");

        if (str_ends_with($id, '+')) {
            return preg_replace('/-(only|or-later)$/', '', substr($id, 0, -1)) . '-or-later';
        }

        return self::DEPRECATED_IDS[$id] ?? $id;
    }

    /**
     * Whether a package's license declaration is in the list: a Composer
     * array means "or", so one element in the list is enough; an `OR`
     * expression passes on the same rule, an `AND` expression only when every
     * operand is in the list, and a `WITH` expression or a non-SPDX name never.
     *
     * @param list<string> $declared the license field, as an array
     * @param list<string> $accepted
     */
    public static function licenseAccepted(array $declared, array $accepted): bool
    {
        foreach ($declared as $declaration) {
            foreach (preg_split('/\s+OR\s+/', trim($declaration, " \t()")) ?: [] as $alternative) {
                $operands = array_map(self::normaliseLicense(...), preg_split('/\s+AND\s+/', trim($alternative, " \t()")) ?: []);

                if ($operands !== [] && array_diff($operands, $accepted) === []) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * What keeps a target from shipping its vendored packages: a package with
     * no declared license, or one outside the list of the target.
     *
     * @param array<string, mixed> $packages name => entry of `composer licenses --format=json` (`license` is a list)
     *
     * @return list<string>
     */
    public static function vendorLicenseProblems(array $packages, string $target): array
    {
        $problems = [];

        foreach ($packages as $name => $package) {
            $declared = \is_array($package) && \is_array($package['license'] ?? null) ? array_values(array_filter($package['license'], \is_string(...))) : [];

            if ($declared === []) {
                $problems[] = $name . ' declares no license';
            } elseif (!self::licenseAccepted($declared, self::VENDOR_LICENSES[$target])) {
                $problems[] = $name . ' is under ' . implode(' or ', $declared) . ', outside the list of the ' . $target . ' target';
            }
        }

        return $problems;
    }

    /**
     * What keeps a target from shipping the npm packages of its ui bundle: an
     * entry of the module list the ui build writes (`.vite/third-party.json`)
     * with no declared license, or one outside the list of the target.
     *
     * @param list<mixed> $packages the entries of the module list (`name`, `version`, `license`)
     *
     * @return list<string>
     */
    public static function npmLicenseProblems(array $packages, string $target): array
    {
        $problems = [];

        foreach ($packages as $package) {
            $name = \is_array($package) && \is_string($package['name'] ?? null) ? $package['name'] . '@' . ($package['version'] ?? '') : 'an unnamed module';
            $license = \is_array($package) && \is_string($package['license'] ?? null) ? trim($package['license']) : '';

            if ($license === '') {
                $problems[] = $name . ' declares no license';
            } elseif (!self::licenseAccepted([$license], self::VENDOR_LICENSES[$target])) {
                $problems[] = $name . ' is under ' . $license . ', outside the list of the ' . $target . ' target';
            }
        }

        return $problems;
    }

    /**
     * A license declaration in the vocabulary of Moodle's thirdpartylibs.xml:
     * `[license, licenseversion]`. The alternatives of a Composer array or an
     * `OR` expression that map are kept, the operands of an `AND` expression
     * must all map, and several names or versions are joined by `/` as Moodle
     * core writes them (`BSD/LGPL`, `3-Clause/2.1+`). Only the ids of the lists
     * are mapped; `null` when nothing maps, which the build refuses.
     *
     * @param list<string> $declared the license field, as an array
     *
     * @return null|array{string, string}
     */
    public static function moodleLicense(array $declared): ?array
    {
        $names = [];
        $versions = [];

        foreach ($declared as $declaration) {
            foreach (preg_split('/\s+OR\s+/', trim($declaration, " \t()")) ?: [] as $alternative) {
                $mapped = [];
                foreach (preg_split('/\s+AND\s+/', trim($alternative, " \t()")) ?: [] as $operand) {
                    $mapped[] = self::MOODLE_LICENSES[self::normaliseLicense($operand)] ?? null;
                }

                if ($mapped === [] || \in_array(null, $mapped, true)) {
                    continue;
                }

                foreach ($mapped as [$name, $version]) {
                    $names[] = $name;
                    $versions[] = $version;
                }
            }
        }

        if ($names === []) {
            return null;
        }

        return [
            implode('/', array_values(array_unique($names))),
            implode('/', array_values(array_unique(array_filter($versions, static fn (string $version): bool => $version !== '')))),
        ];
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
