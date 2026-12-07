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

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * @internal
 */
#[CoversClass(LibraryTestIndex::class)]
final class LibraryTestIndexTest extends TestCase
{
    private string $checkout;

    protected function setUp(): void
    {
        $this->checkout = sys_get_temp_dir() . '/lib-test-index-' . bin2hex(random_bytes(4));
        mkdir($this->checkout . '/tests/Bus', 0o777, true);
        mkdir($this->checkout . '/tests/Http', 0o777, true);

        $this->write('tests/Bus/ImportTest.php', "<?php\nnamespace Lib\\Tests\\Other;\nuse Lib\\Bus\\Imported;\n\$x = new Imported();\n");
        $this->write('tests/Bus/AliasTest.php', "<?php\nnamespace Lib\\Tests\\Other;\nuse Lib\\Bus\\Aliased as Renamed;\n\$x = new Renamed();\n\$x->run();\n");
        $this->write('tests/Bus/MirrorTest.php', "<?php\nnamespace Lib\\Tests\\Bus;\n\$x = new Mirrored();\n");
        $this->write('tests/Http/QualifiedTest.php', "<?php\nnamespace Lib\\Tests\\Http;\n\$x = \\Lib\\Bus\\Qualified::class;\n\$m = 'build';\n");
        $this->write('tests/Http/ShortOnlyTest.php', "<?php\nnamespace Lib\\Tests\\Http;\n\$x = new Mirrored();\n\$y = new ImportedTwin();\n");
    }

    protected function tearDown(): void
    {
        foreach (glob($this->checkout . '/tests/*/*.php') ?: [] as $file) {
            unlink($file);
        }

        foreach (['/tests/Bus', '/tests/Http', '/tests', ''] as $dir) {
            rmdir($this->checkout . $dir);
        }
    }

    #[Test]
    public function aClassIsFoundByImportAliasMirroredNamespaceAndFullName(): void
    {
        $index = new LibraryTestIndex($this->checkout, 'Lib\\');

        self::assertSame(5, $index->fileCount());
        self::assertSame(['tests/Bus/ImportTest.php'], $index->filesReferencing('Lib\Bus\Imported'));
        self::assertSame(['tests/Bus/AliasTest.php'], $index->filesReferencing('Lib\Bus\Aliased'));
        self::assertSame(['tests/Http/QualifiedTest.php'], $index->filesReferencing('Lib\Bus\Qualified'));
    }

    #[Test]
    public function aShortNameCountsOnlyFromTheMirroredNamespace(): void
    {
        $index = new LibraryTestIndex($this->checkout, 'Lib\\');

        // tests/Http/ShortOnlyTest.php names Mirrored from Lib\Tests\Http, which
        // mirrors Lib\Http, not Lib\Bus.
        self::assertSame(['tests/Bus/MirrorTest.php'], $index->filesReferencing('Lib\Bus\Mirrored'));
        self::assertSame([], $index->filesReferencing('Lib\Bus\Missing'));
    }

    #[Test]
    public function aMethodNeedsTheClassAndACallOrAQuotedName(): void
    {
        $index = new LibraryTestIndex($this->checkout, 'Lib\\');

        self::assertSame(['tests/Bus/AliasTest.php'], $index->filesReferencing('Lib\Bus\Aliased::run'));
        self::assertSame(['tests/Http/QualifiedTest.php'], $index->filesReferencing('Lib\Bus\Qualified::build'));
        self::assertSame([], $index->filesReferencing('Lib\Bus\Aliased::stop'));
        self::assertSame([], $index->filesReferencing('Lib\Bus\Imported::run'));
    }

    #[Test]
    public function anInstalledPackageWithoutTestsIsRefused(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('has no tests/ directory');

        new LibraryTestIndex($this->checkout . '/tests/Bus', 'Lib\\');
    }

    private function write(string $path, string $code): void
    {
        file_put_contents($this->checkout . '/' . $path, $code);
    }
}
