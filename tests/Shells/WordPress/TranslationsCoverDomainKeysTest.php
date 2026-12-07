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

namespace Middag\Demo\Helpdesk\Tests\Shells\WordPress;

use FilesystemIterator;
use Middag\Demo\Helpdesk\Tests\Build\BuildTargetWordPressArtifactTest;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SimpleXMLElement;
use SplFileInfo;

/**
 * The language files of the WordPress artifact against the domain (DEMO-001,
 * "Translations"): every id the domain asks for through its translator is a
 * msgid of the plugin's text domain with the English text of the catalogue,
 * in the .po and in the .mo WordPress loads. A domain key missing from the
 * shell's catalogue fails here before it reaches a site as its raw id.
 *
 * @internal
 */
#[CoversNothing]
final class TranslationsCoverDomainKeysTest extends TestCase
{
    private static string $work = '';

    /** @var array<string, string> msgid => msgstr of the built .mo */
    private static array $mo = [];

    private static string $po = '';

    public static function setUpBeforeClass(): void
    {
        self::$work = sys_get_temp_dir() . '/demo-build-wordpress-lang-' . bin2hex(random_bytes(4));
        mkdir(self::$work . '/ui', 0o755, true);
        file_put_contents(self::$work . '/ui/manifest.json', "{}\n");

        [$status, $output] = BuildTargetWordPressArtifactTest::build(self::$work . '/middag-helpdesk', self::$work . '/ui', ['--no-zip']);
        self::assertSame(0, $status, $output);

        self::$mo = self::readMo(self::$work . '/middag-helpdesk/languages/middag-helpdesk-en_US.mo');
        self::$po = (string) file_get_contents(self::$work . '/middag-helpdesk/languages/middag-helpdesk-en_US.po');
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$work !== '' && is_dir(self::$work)) {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(self::$work, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $entry) {
                $entry->isDir() && !$entry->isLink() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
            }

            rmdir(self::$work);
        }
    }

    #[Test]
    public function everyKeyTheDomainAsksForIsInTheShellsCatalogue(): void
    {
        $asked = $this->askedIds();
        self::assertNotSame([], $asked);

        self::assertSame([], array_values(array_diff($asked, array_keys(self::$mo))), 'ids the domain asks for that the .mo lacks');

        foreach ($asked as $id) {
            self::assertStringContainsString('msgid "' . $id . '"', self::$po, $id . ' is in the .po');
        }
    }

    #[Test]
    public function everyCatalogueIdCarriesItsEnglishText(): void
    {
        $catalogue = new SimpleXMLElement((string) file_get_contents(\dirname(__DIR__, 3) . '/domain/translations/helpdesk.en.xlf'));
        $catalogue->registerXPathNamespace('x', 'urn:oasis:names:tc:xliff:document:1.2');

        $units = $catalogue->xpath('//x:trans-unit') ?: [];
        self::assertNotSame([], $units);

        foreach ($units as $unit) {
            self::assertSame((string) $unit->target, self::$mo[(string) $unit['id']] ?? null, (string) $unit['id']);
        }

        self::assertStringContainsString('X-Domain: middag-helpdesk', self::$mo[''] ?? '');
    }

    /**
     * The ids the domain passes to its translator.
     *
     * @return list<string>
     */
    private function askedIds(): array
    {
        $asked = [];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(\dirname(__DIR__, 3) . '/domain', FilesystemIterator::SKIP_DOTS));

        foreach ($iterator as $file) {
            if ($file instanceof SplFileInfo && $file->getExtension() === 'php') {
                preg_match_all('/->(?:text|trans)\(\s*\'([^\']+)\'/', (string) file_get_contents($file->getPathname()), $matches);
                $asked = [...$asked, ...$matches[1]];
            }
        }

        $asked = array_values(array_unique($asked));
        sort($asked);

        return $asked;
    }

    /**
     * The entries of a GNU gettext .mo file (little-endian, as the build writes it).
     *
     * @return array<string, string>
     */
    private static function readMo(string $path): array
    {
        $data = (string) file_get_contents($path);
        $header = unpack('Vmagic/Vrevision/Vcount/Voriginals/Vtranslations', substr($data, 0, 20));
        self::assertIsArray($header);
        self::assertSame(0x950412DE, $header['magic'], 'a little-endian .mo');
        $entries = [];

        for ($i = 0; $i < $header['count']; ++$i) {
            $original = unpack('Vlength/Voffset', substr($data, $header['originals'] + 8 * $i, 8));
            $translation = unpack('Vlength/Voffset', substr($data, $header['translations'] + 8 * $i, 8));
            self::assertIsArray($original);
            self::assertIsArray($translation);
            $entries[substr($data, $original['offset'], $original['length'])] = substr($data, $translation['offset'], $translation['length']);
        }

        return $entries;
    }
}
