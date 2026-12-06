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

use Middag\Demo\Helpdesk\Shell\Standalone\Security\DeferredSession;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * The standalone shell holds exactly the classes of the closed table of
 * DEMO-002 ("Standalone shell"), read from the decision record itself. A class
 * the table does not list, or a row without its class, fails, except the
 * entries of DEVIATIONS, each with the reason it exists.
 *
 * @internal
 */
#[CoversNothing]
final class ShellClassesDeclaredTest extends TestCase
{
    /**
     * Shell classes that the DEMO-002 table does not list yet, each with its reason.
     */
    private const array DEVIATIONS = [
        DeferredSession::class => 'StandaloneApp::create() takes the authenticator as an instance, built before the container that owns the session; the framework SessionAuthenticator needs that session. Removed when the composition can build the framework authenticator itself.',
    ];

    #[Test]
    public function theShellClassesAreTheRowsOfTheDecisionTable(): void
    {
        $table = $this->tableClasses();
        $declared = $this->declaredClasses();

        self::assertNotEmpty($table, 'the DEMO-002 standalone table was read');
        self::assertSame([], array_values(array_diff($declared, $table, array_keys(self::DEVIATIONS))), 'a shell class without a row in DEMO-002');
        self::assertSame([], array_values(array_diff($table, $declared)), 'a DEMO-002 row without its class');
    }

    #[Test]
    public function everyDeviationStillExists(): void
    {
        foreach (array_keys(self::DEVIATIONS) as $class) {
            self::assertTrue(class_exists($class), $class . ' is gone: drop it from DEVIATIONS');
            self::assertNotContains($class, $this->tableClasses(), $class . ' has a row now: drop it from DEVIATIONS');
        }
    }

    /**
     * @return list<string>
     */
    private function tableClasses(): array
    {
        $record = (string) file_get_contents(\dirname(__DIR__, 2) . '/docs/decisions/DEMO-002-shell-boundary.md');
        $start = strpos($record, '### Standalone shell');
        $end = strpos($record, '### Standalone host files without a class');
        self::assertNotFalse($start);
        self::assertNotFalse($end);

        preg_match_all('/^\| `(Middag\\\Demo\\\Helpdesk\\\Shell\\\Standalone\\\[^`]+)` \|/m', substr($record, $start, $end - $start), $matches);
        $classes = $matches[1];
        sort($classes);

        return $classes;
    }

    /**
     * @return list<string>
     */
    private function declaredClasses(): array
    {
        $root = \dirname(__DIR__, 2) . '/shells/standalone/src';
        $classes = [];
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS));

        foreach ($files as $file) {
            if (!$file instanceof SplFileInfo || $file->getExtension() !== 'php') {
                continue;
            }

            $source = (string) file_get_contents($file->getPathname());
            if (preg_match('/^namespace ([^;]+);/m', $source, $namespace) === 1 && preg_match_all('/^(?:final |abstract |readonly )*(?:class|interface|trait|enum) (\w+)/m', $source, $names) > 0) {
                foreach ($names[1] as $name) {
                    $classes[] = $namespace[1] . '\\' . $name;
                }
            }
        }

        sort($classes);

        return $classes;
    }
}
