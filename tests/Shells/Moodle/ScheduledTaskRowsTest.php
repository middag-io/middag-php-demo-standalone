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

namespace Middag\Demo\Helpdesk\Tests\Shells\Moodle;

use advanced_testcase;
use Middag\Demo\Helpdesk\Tests\Shells\Moodle\Support\HelpdeskTestContainer;
use Middag\Framework\Bus\Schedule\RecurringCommandCatalog;
use Middag\Framework\Bus\Schedule\RecurringCommandDeclaration;
use Middag\Moodle\Bus\AbstractRecurringCommandTask;
use Middag\Moodle\Bus\ScheduledTaskProjection;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * The scheduled tasks of the help desk on Moodle (DEMO-002, "Moodle host
 * callbacks"; MDL-027, items 18 to 20): the rows of db/tasks.php are the
 * entries of the composition's RecurringCommandCatalog, one task class per
 * recurring command, each row is the adapter's projection of the command's
 * #[RecurringCommand], and the schedule Moodle installed is that projection.
 * A schedule changed only in the attribute, with no version bump, leaves the
 * installed rows behind and fails the last test.
 *
 * Runs in Moodle's PHPUnit against the installed plugin, never in the root
 * suite (phpunit.xml excludes it).
 *
 * @internal
 */
#[CoversNothing]
final class ScheduledTaskRowsTest extends advanced_testcase
{
    private const array CRON_FIELDS = ['minute', 'hour', 'day', 'month', 'dayofweek'];

    public function testTheRowsAreTheRecurringCommandsOfTheCatalogOneTaskClassEach(): void
    {
        $catalog = HelpdeskTestContainer::compile()->get(RecurringCommandCatalog::class);
        self::assertInstanceOf(RecurringCommandCatalog::class, $catalog);

        $catalogued = array_values(array_unique(array_map(static fn (RecurringCommandDeclaration $declaration): string => $declaration->commandClass, $catalog->all())));
        sort($catalogued);

        $rows = $this->rows();
        $classes = array_column($rows, 'classname');
        self::assertSame($classes, array_values(array_unique($classes)), 'one row per task class');

        $commands = [];
        foreach ($classes as $class) {
            self::assertTrue(is_subclass_of($class, AbstractRecurringCommandTask::class), $class);
            $commands[] = $class::commandClass();
        }

        self::assertSame(\count($commands), \count(array_unique($commands)), 'one task class per recurring command');
        sort($commands);
        self::assertNotSame([], $catalogued);
        self::assertSame($catalogued, $commands);
    }

    public function testEachRowIsTheProjectionOfItsCommandsAttribute(): void
    {
        foreach ($this->rows() as $row) {
            self::assertSame(ScheduledTaskProjection::row($row['classname']), $row, $row['classname']);
        }
    }

    public function testTheInstalledScheduleIsTheProjection(): void
    {
        global $DB;

        foreach ($this->rows() as $row) {
            $installed = $DB->get_record('task_scheduled', ['classname' => '\\' . $row['classname']], '*', MUST_EXIST);
            self::assertSame('local_middaghelpdesk', $installed->component);
            foreach (self::CRON_FIELDS as $field) {
                self::assertSame($row[$field], $installed->{$field}, $row['classname'] . ' ' . $field);
            }
        }
    }

    /**
     * @return list<array{classname: class-string<AbstractRecurringCommandTask>, blocking: int, minute: string, hour: string, day: string, month: string, dayofweek: string, disabled: int}>
     */
    private function rows(): array
    {
        global $CFG;

        $tasks = [];

        require $CFG->dirroot . '/local/middaghelpdesk/db/tasks.php';

        return array_values($tasks);
    }
}
