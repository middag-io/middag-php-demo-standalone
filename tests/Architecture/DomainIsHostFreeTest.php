<?php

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
 * `domain/` is host-free (DEMO-001): it imports nothing of Moodle, WordPress,
 * their adapters (`Middag\Moodle`, `Middag\WordPress`) or a shell, calls no host
 * function and reads no global state. Each fixture under Fixtures/Domain must
 * make the scanner fail, so the guard cannot silently pass.
 *
 * @internal
 */
#[CoversNothing]
final class DomainIsHostFreeTest extends TestCase
{
    #[Test]
    public function theDomainFolderIsHostFree(): void
    {
        self::assertSame([], DomainScanner::scanDirectory(\dirname(__DIR__, 2) . '/domain'));
    }

    #[Test]
    #[DataProvider('fixtures')]
    public function everyFixtureFails(string $fixture, string $expected): void
    {
        $problems = DomainScanner::scanFile(__DIR__ . '/Fixtures/Domain/' . $fixture);

        self::assertNotSame([], $problems, $fixture . ' must fail');
        self::assertStringContainsString($expected, implode("\n", $problems));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function fixtures(): iterable
    {
        yield 'moodle adapter import' => ['ImportsMoodleAdapter.php', 'Middag\Moodle\\'];

        yield 'wordpress adapter import' => ['ImportsWordPressAdapter.php', 'Middag\WordPress\\'];

        yield 'moodle core class' => ['UsesMoodleCoreClass.php', 'core\context\system'];

        yield 'wordpress function' => ['CallsWordPressFunction.php', 'wp_get_current_user()'];

        yield 'moodle function' => ['CallsMoodleFunction.php', 'require_login()'];

        yield 'global database' => ['UsesGlobalDatabase.php', '`global`'];

        yield 'host constant' => ['NamesHostConstant.php', 'ABSPATH'];

        yield 'shell import' => ['ImportsTheShell.php', 'refused in the domain'];

        yield 'facade' => ['UsesAFacade.php', 'Middag\Framework\Kernel\Facade\\'];

        yield 'password hasher' => ['UsesThePasswordHasher.php', 'Symfony\Component\PasswordHasher\\'];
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
}
