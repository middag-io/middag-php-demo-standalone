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

use Middag\Demo\Build\LicenseRules;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Licensing per folder (DEMO-003): every tracked covered source file carries
 * one SPDX identifier, the one of its folder, and a copyright line in its
 * leading comment; the manifests carry the license of their folder; NOTICE
 * names each folder license; LICENSES/ holds a text for each identifier in
 * use. The fixtures prove the rules fail: an Apache-2.0 header under a host
 * shell, a GPL header in the domain, a missing, doubled, misplaced or compound
 * header, and a wrong manifest field.
 *
 * It reads `git ls-files`, so an untracked scratch file neither passes nor
 * fails it. CI runs it as the step "License per folder".
 *
 * @internal
 */
#[CoversNothing]
final class LicensePerFolderTest extends TestCase
{
    /** SHA-256 of each text in LICENSES/. */
    private const array TEXTS = [
        'Apache-2.0' => 'cfc7749b96f63bd31c3c42b5c471bf756814053e847c10f3eb003417bc523d30',
        'GPL-2.0-or-later' => 'edaef632cbb643e4e7a221717a6c441a4c1a7c918e6e4d56debc3d8739b233f6',
        'GPL-3.0-or-later' => '3972dc9744f6499f0f9b2dbf76696f2ae7ad8af9b23dde66d6af86c9dfb36986',
    ];

    private const string FIXTURES = __DIR__ . '/Fixtures/License/';

    /** @var null|array<string, string> covered path => contents */
    private static ?array $covered = null;

    #[Test]
    public function everySourceFileHasOneSpdxIdAndACopyrightLine(): void
    {
        self::assertGreaterThan(300, \count($this->covered()), 'the covered file list looks truncated');
        self::assertSame([], $this->violations('/no SPDX|SPDX license identifiers;/'));
    }

    #[Test]
    public function headerSitsInTheLeadingComment(): void
    {
        self::assertSame([], $this->violations('/not in the leading comment|no SPDX copyright line/'));
    }

    #[Test]
    public function noFileHasTwoSpdxIds(): void
    {
        self::assertSame([], $this->violations('/\d+ SPDX license identifiers/'));
    }

    #[Test]
    public function rootAndStandaloneFilesAreApache(): void
    {
        self::assertSame([], $this->violations('/does not match its folder; expected "Apache-2\.0"/'));
    }

    #[Test]
    public function moodleShellFilesAreGpl3OrLater(): void
    {
        self::assertSame([], $this->violations('/^shells\/moodle\//'));
    }

    #[Test]
    public function moodleBoilerplateAgreesWithSpdx(): void
    {
        $checked = 0;
        $problems = [];

        foreach ($this->covered() as $path => $contents) {
            if (!str_starts_with($path, 'shells/moodle/')) {
                continue;
            }

            ++$checked;
            $boilerplate = str_contains($contents, '// This file is part of Moodle - https://moodle.org/')
                && str_contains($contents, '// the Free Software Foundation, either version 3 of the License, or');

            if (!$boilerplate || LicenseRules::identifiers($contents) !== ['GPL-3.0-or-later']) {
                $problems[] = $path;
            }
        }

        self::assertGreaterThan(0, $checked, 'the Moodle shell has source files');
        self::assertSame([], $problems, 'each Moodle file carries the GPL v3 or later boilerplate and the same SPDX id');
    }

    #[Test]
    public function wordpressShellFilesAreGpl2OrLater(): void
    {
        self::assertSame([], $this->violations('/^shells\/wordpress\//'));
    }

    #[Test]
    public function noGplOutsideHostShells(): void
    {
        self::assertSame([], $this->violations('/identifier "GPL[^"]*" does not match its folder; expected "Apache-2\.0"/'));
    }

    #[Test]
    public function noApacheInsideHostShells(): void
    {
        self::assertSame([], $this->violations('/identifier "Apache-2\.0" does not match its folder; expected "GPL/'));
    }

    #[Test]
    public function noRefusedOrCompoundIdentifier(): void
    {
        self::assertSame([], $this->violations('/refused or compound/'));
    }

    #[Test]
    public function composerLicenseFieldsMatchTheFolder(): void
    {
        $manifests = array_values(array_filter($this->tracked(), static fn (string $path): bool => preg_match('#^(shells/[^/]+/)?composer\.json$#', $path) === 1));
        self::assertContains('composer.json', $manifests);
        self::assertContains('shells/standalone/composer.json', $manifests);

        $violations = [];
        foreach ($manifests as $path) {
            $violations = [...$violations, ...LicenseRules::manifestViolations($path, $this->read($path))];
        }

        self::assertSame([], $violations);
    }

    #[Test]
    public function packageJsonLicenseFieldsMatchTheFolder(): void
    {
        $violations = [];
        foreach (['ui/package.json', 'e2e/package.json'] as $path) {
            $violations = [...$violations, ...LicenseRules::manifestViolations($path, $this->read($path))];
        }

        self::assertSame([], $violations);
    }

    #[Test]
    public function licenseFilesAreByteIdenticalToTheirTexts(): void
    {
        self::assertSame($this->read('LICENSES/Apache-2.0.txt'), $this->read('LICENSE'));
        self::assertSame($this->read('LICENSES/GPL-3.0-or-later.txt'), $this->read('shells/moodle/LICENSE'));
        self::assertStringEndsWith($this->read('LICENSES/GPL-2.0-or-later.txt'), $this->read('shells/wordpress/LICENSE'));

        foreach (self::TEXTS as $id => $sha) {
            self::assertSame($sha, hash('sha256', $this->read('LICENSES/' . $id . '.txt')), 'LICENSES/' . $id . '.txt is not the published text');
        }
    }

    #[Test]
    public function wordpressLicenseCarriesTheArtifactNote(): void
    {
        $gpl2 = $this->read('LICENSES/GPL-2.0-or-later.txt');

        self::assertSame([], $this->notePlaces($this->read('shells/wordpress/LICENSE'), $gpl2));

        $withoutNote = file_get_contents(self::FIXTURES . 'wordpress-license-without-note.txt.fixture') . $gpl2;
        self::assertNotSame([], $this->notePlaces($withoutNote, $gpl2), 'a LICENSE whose note does not say the zip is under the GNU GPL version 3 fails');
        self::assertNotSame([], $this->notePlaces($gpl2, $gpl2), 'the bare GPL-2.0-or-later text fails');
    }

    #[Test]
    public function wordpressPluginHeaderLicense(): void
    {
        $header = (string) file_get_contents(\dirname(__DIR__, 2) . '/shells/wordpress/middag-helpdesk.php', false, null, 0, 8192);
        $readme = $this->read('shells/wordpress/readme.txt');

        foreach (['main file header' => $header, 'readme.txt' => $readme] as $source => $contents) {
            self::assertMatchesRegularExpression('/^(?: \* )?License: GPL-2\.0-or-later$/m', $contents, $source);
            self::assertMatchesRegularExpression('/^(?: \* )?License URI: https:\/\/www\.gnu\.org\/licenses\/gpl-2\.0\.html$/m', $contents, $source);
        }

        preg_match('/^ \* Version: (\S+)$/m', $header, $version);
        self::assertMatchesRegularExpression('/^Stable tag: ' . preg_quote($version[1] ?? '', '/') . '$/m', $readme, 'readme.txt names the version of the main file');
    }

    #[Test]
    public function licensesDirectoryMatchesUsedIds(): void
    {
        $used = [];
        foreach ($this->covered() as $contents) {
            if (preg_match('/' . preg_quote(LicenseRules::ID_TAG, '/') . ' (\S+)/', $contents, $match) === 1) {
                $used[$match[1]] = true;
            }
        }

        $texts = array_map(static fn (string $path): string => basename($path, '.txt'), array_values(array_filter($this->tracked(), static fn (string $path): bool => str_starts_with($path, 'LICENSES/'))));
        $used = array_keys($used);
        sort($used);
        sort($texts);

        self::assertSame($used, $texts);
        self::assertSame(array_keys(self::TEXTS), $texts, 'every text in LICENSES/ has its SHA-256 in this test');
    }

    #[Test]
    public function noticeNamesEachFolderLicense(): void
    {
        $notice = $this->read('NOTICE');

        self::assertStringContainsString('Licensed under the Apache License, Version 2.0', $notice);
        self::assertStringContainsString('Licenses by folder', $notice);
        self::assertMatchesRegularExpression('/shells\/standalone\/\s*\|\s*Apache-2\.0/', $notice);
        self::assertMatchesRegularExpression('/shells\/moodle\/\s*\|\s*GPL-3\.0-or-later/', $notice);
        self::assertMatchesRegularExpression('/shells\/wordpress\/\s*\|\s*GPL-2\.0-or-later/', $notice);
        self::assertMatchesRegularExpression('/bundle domain\/ under Apache-2\.0 and be\s+distributed under the GNU GPL version 3/', $notice);
    }

    #[Test]
    #[DataProvider('wrongFixtures')]
    public function wrongHeaderFixturesFail(string $fixture, string $path, string $expected): void
    {
        $violations = $this->check($path, (string) file_get_contents(self::FIXTURES . $fixture));

        self::assertNotSame([], $violations);
        self::assertStringContainsString($expected, implode("\n", $violations));
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function wrongFixtures(): iterable
    {
        yield 'Apache-2.0 header under the Moodle shell' => ['apache-header.php.fixture', 'shells/moodle/classes/example.php', 'identifier "Apache-2.0" does not match its folder; expected "GPL-3.0-or-later"'];

        yield 'Apache-2.0 header under the WordPress shell' => ['apache-header.ts.fixture', 'shells/wordpress/ui/example.ts', 'identifier "Apache-2.0" does not match its folder; expected "GPL-2.0-or-later"'];

        yield 'GPL-3.0 header under the WordPress shell' => ['gpl3-header.php.fixture', 'shells/wordpress/src/Example.php', 'expected "GPL-2.0-or-later"'];

        yield 'GPL header in the domain' => ['gpl3-header.php.fixture', 'domain/Example.php', 'identifier "GPL-3.0-or-later" does not match its folder; expected "Apache-2.0"'];

        yield 'GPL header in the standalone shell' => ['gpl2-header.php.fixture', 'shells/standalone/src/Example.php', 'expected "Apache-2.0"'];

        yield 'missing header' => ['missing-header.php.fixture', 'domain/Example.php', 'no SPDX license identifier'];

        yield 'doubled header' => ['doubled-header.php.fixture', 'domain/Example.php', '2 SPDX license identifiers'];

        yield 'header after declare' => ['header-after-declare.php.fixture', 'domain/Example.php', 'not in the leading comment'];

        yield 'no copyright line' => ['no-copyright.php.fixture', 'domain/Example.php', 'no SPDX copyright line'];

        yield 'compound identifier' => ['compound-header.php.fixture', 'shells/moodle/lib.php', 'refused or compound'];

        yield 'Apache-2.0 shell script under the Moodle shell' => ['apache-header.sh.fixture', 'shells/moodle/bin/run', 'expected "GPL-3.0-or-later"'];

        yield 'Apache-2.0 manifest in the Moodle shell' => ['apache-composer.json.fixture', 'shells/moodle/composer.json', 'license field "Apache-2.0" does not match its folder; expected "GPL-3.0-or-later"'];

        yield 'array license field' => ['array-composer.json.fixture', 'shells/standalone/composer.json', 'does not match its folder'];
    }

    #[Test]
    #[DataProvider('rightFixtures')]
    public function rightHeaderFixturesPass(string $fixture, string $path): void
    {
        self::assertSame([], $this->check($path, (string) file_get_contents(self::FIXTURES . $fixture)));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function rightFixtures(): iterable
    {
        yield 'Apache-2.0 in the domain' => ['apache-header.php.fixture', 'domain/Example.php'];

        yield 'Apache-2.0 in the standalone shell' => ['apache-header.php.fixture', 'shells/standalone/src/Example.php'];

        yield 'Apache-2.0 TypeScript in the ui' => ['apache-header.ts.fixture', 'ui/src/example.ts'];

        yield 'Apache-2.0 shell script with a shebang' => ['apache-header.sh.fixture', 'docker/example'];

        yield 'GPL-3.0-or-later in the Moodle shell' => ['gpl3-header.php.fixture', 'shells/moodle/lib.php'];

        yield 'GPL-2.0-or-later in the WordPress shell' => ['gpl2-header.php.fixture', 'shells/wordpress/plugin.php'];

        yield 'the license lines inside the WordPress plugin header' => ['wordpress-plugin-header.php.fixture', 'shells/wordpress/middag-helpdesk.php'];

        yield 'a blank line after the Moodle boilerplate' => ['moodle-boilerplate.php.fixture', 'shells/moodle/lib.php'];
    }

    #[Test]
    public function identifiersSurviveATrailingSpaceAndACrlf(): void
    {
        $tag = LicenseRules::ID_TAG;

        self::assertSame(['Apache-2.0'], LicenseRules::identifiers("<?php\r\n\r\n// {$tag} Apache-2.0\r\n"));
        self::assertSame(['GPL-3.0-or-later'], LicenseRules::identifiers("// {$tag} GPL-3.0-or-later \n"));
        self::assertSame(['Apache-2.0'], LicenseRules::identifiers("#!/bin/sh\n# {$tag}\tApache-2.0\t\n"));
        self::assertSame(['GPL-2.0-or-later'], LicenseRules::identifiers("<?php\n/**\n * Plugin Name: Example\n * {$tag} GPL-2.0-or-later\n */\n"));
        self::assertSame([''], LicenseRules::identifiers("// {$tag}\n"));
    }

    #[Test]
    public function identifiersSurviveABomAnIndentAndAOneLineBlockComment(): void
    {
        $tag = LicenseRules::ID_TAG;

        self::assertSame(['Apache-2.0'], LicenseRules::identifiers("\u{FEFF}// {$tag} Apache-2.0\n"));
        self::assertSame(['Apache-2.0'], LicenseRules::identifiers("<?php\n\n    // {$tag} Apache-2.0\n"));
        self::assertSame(['Apache-2.0'], LicenseRules::identifiers("\t# {$tag} Apache-2.0\n"));
        self::assertSame(['GPL-2.0-or-later'], LicenseRules::identifiers("/* {$tag} GPL-2.0-or-later */\n"));
        self::assertSame(['GPL-3.0-or-later'], LicenseRules::identifiers("<?php\n/** {$tag} GPL-3.0-or-later*/\r\n"));
        self::assertSame(['GPL-2.0-or-later'], LicenseRules::identifiers("<?php\n/*\n{$tag} GPL-2.0-or-later\n*/\n"), 'a bare line inside a block comment');
    }

    #[Test]
    public function headersSurviveABomAnIndentATabAndOneLineBlockComments(): void
    {
        $tag = LicenseRules::ID_TAG;
        $copyright = LicenseRules::COPYRIGHT_TAG;

        self::assertSame([], LicenseRules::headerViolations('domain/X.php', "\u{FEFF}<?php\n\n// {$tag} Apache-2.0\n// {$copyright} 2026 MIDDAG\n"), 'a byte order mark');
        self::assertSame([], LicenseRules::headerViolations('domain/X.php', "<?php\n\n  // {$tag} Apache-2.0\n  // {$copyright} 2026 MIDDAG\n"), 'an indented marker');
        self::assertSame([], LicenseRules::headerViolations('ui/src/x.ts', "// {$tag}\tApache-2.0\n//\t{$copyright}\t2026 MIDDAG\n"), 'a tab after the tag');
        self::assertSame([], LicenseRules::headerViolations('shells/moodle/lib.php', "<?php\n\n/* {$tag} GPL-3.0-or-later */\n/* {$copyright} 2026 MIDDAG */\n"), 'one-line block comments, the closing marker cut from the id');
        self::assertSame([], LicenseRules::headerViolations('domain/X.php', "<?php\n\n/** {$tag} Apache-2.0 */\n// {$copyright} 2026 MIDDAG\n"), 'a one-line docblock before a line comment');

        self::assertSame([], LicenseRules::headerViolations('shells/wordpress/x.php', "<?php\n/*\n{$tag} GPL-2.0-or-later\n{$copyright} 2026 MIDDAG\n*/\n"), 'bare lines inside a block comment, which identifiers() reads too');

        $compound = LicenseRules::headerViolations('domain/X.php', "<?php\n\n/* {$tag} Apache-2.0 OR MIT */\n/* {$copyright} 2026 MIDDAG */\n");
        self::assertStringContainsString('refused or compound identifier "Apache-2.0 OR MIT"', implode("\n", $compound), 'a compound expression is still refused');
    }

    #[Test]
    public function theBuildRefusesAnIdentifierWithNoText(): void
    {
        $root = \dirname(__DIR__, 2);

        self::assertSame([], LicenseRules::missingTexts(['Apache-2.0', 'Apache-2.0'], $root));
        self::assertSame(['no text in LICENSES/ for the identifier MIT'], LicenseRules::missingTexts(['MIT'], $root));
        self::assertSame(['an SPDX license identifier line names no identifier'], LicenseRules::missingTexts([''], $root));
        self::assertSame(['no text in LICENSES/ for the identifier ../LICENSE'], LicenseRules::missingTexts(['../LICENSE'], $root));
    }

    #[Test]
    public function fixturesAreNotCovered(): void
    {
        self::assertFalse(LicenseRules::isCovered('tests/Build/Fixtures/License/missing-header.php.fixture', '<?php'));
        self::assertFalse(LicenseRules::isCovered('vendor/acme/lib/src/A.php', '<?php'));
        self::assertFalse(LicenseRules::isCovered('ui/dist/assets/app.js', ''));
        self::assertTrue(LicenseRules::isCovered('shells/standalone/bin/console', "#!/usr/bin/env php\n<?php"));
        self::assertFalse(LicenseRules::isCovered('Makefile', 'all:'));
    }

    /**
     * A folder or file type quietly dropped from the rules would still leave
     * the total above its floor, so each one the repository holds is named.
     */
    #[Test]
    public function everyOwnedFolderAndFileTypeIsCovered(): void
    {
        foreach (['domain/X.php', 'shells/standalone/src/X.php', 'tests/XTest.php', 'bin/tool.php', 'ui/src/x.ts', 'ui/src/x.tsx', 'ui/src/x.jsx', 'ui/x.config.mts', 'ui/x.config.cts', 'e2e/core/x.spec.ts', 'e2e/scripts/x.mjs', 'bin/run.sh'] as $path) {
            self::assertTrue(LicenseRules::isCovered($path, ''), $path . ' is covered');
        }

        $folders = [];
        foreach (array_keys($this->covered()) as $path) {
            $folders[explode('/', $path, 2)[0]] = true;
        }

        foreach (['domain', 'shells', 'tests', 'bin', 'ui', 'e2e'] as $folder) {
            self::assertArrayHasKey($folder, $folders, $folder . '/ has covered files');
        }
    }

    /**
     * @return list<string>
     */
    private function check(string $path, string $contents): array
    {
        return str_ends_with($path, '.json')
            ? LicenseRules::manifestViolations($path, $contents)
            : LicenseRules::headerViolations($path, $contents);
    }

    /**
     * @return list<string> the header violations of the tracked tree that match a pattern
     */
    private function violations(string $pattern): array
    {
        $violations = [];
        foreach ($this->covered() as $path => $contents) {
            foreach (LicenseRules::headerViolations($path, $contents) as $violation) {
                if (preg_match($pattern, $violation) === 1) {
                    $violations[] = $violation;
                }
            }
        }

        return $violations;
    }

    /**
     * @return array<string, string>
     */
    private function covered(): array
    {
        if (self::$covered === null) {
            self::$covered = [];
            foreach ($this->tracked() as $path) {
                $file = $this->root() . '/' . $path;
                if (is_file($file) && !is_link($file)) {
                    $contents = (string) file_get_contents($file);
                    if (LicenseRules::isCovered($path, $contents)) {
                        self::$covered[$path] = $contents;
                    }
                }
            }
        }

        return self::$covered;
    }

    /**
     * @return list<string>
     */
    private function tracked(): array
    {
        exec('git -C ' . escapeshellarg($this->root()) . ' ls-files -z', $output, $status);

        // An exception, not an assertion: covered() calls this once per class,
        // from whichever test runs first, so an assertion here would move from
        // test to test with the random order.
        if ($status !== 0) {
            throw new RuntimeException('git ls-files failed');
        }

        return array_values(array_filter(explode("\0", implode("\n", $output)), static fn (string $path): bool => $path !== ''));
    }

    /**
     * The statements of the WordPress note missing from a LICENSE, in order:
     * the folder license, the Apache-2.0 domain and its compatibility, the
     * GNU GPL version 3 of the zip, and the pointer to its text.
     *
     * @return list<string>
     */
    private function notePlaces(string $license, string $gpl2): array
    {
        if (!str_ends_with($license, $gpl2)) {
            return ['the LICENSE does not end with the GPL-2.0-or-later text'];
        }

        $note = (string) preg_replace('/\s+/', ' ', substr($license, 0, \strlen($license) - \strlen($gpl2)));
        $statements = [
            'are under the GNU General Public License, version 2 or (at your option) any later version (GPL-2.0-or-later)',
            'bundles domain/ of the MIDDAG help-desk demo, which is under the Apache License 2.0. The Apache License 2.0 is compatible with the GNU GPL version 3 and not with the GNU GPL version 2 alone',
            'is therefore distributed under the GNU GPL version 3',
            'LICENSES/GPL-3.0-or-later.txt',
        ];
        $missing = [];
        $offset = 0;

        foreach ($statements as $statement) {
            $position = strpos($note, $statement, $offset);
            if ($position === false) {
                $missing[] = 'the note does not say, in order: ' . $statement;

                continue;
            }
            $offset = $position + \strlen($statement);
        }

        return $missing;
    }

    private function read(string $path): string
    {
        $contents = file_get_contents($this->root() . '/' . $path);
        self::assertIsString($contents, $path . ' is missing');

        return $contents;
    }

    private function root(): string
    {
        return \dirname(__DIR__, 2);
    }
}
