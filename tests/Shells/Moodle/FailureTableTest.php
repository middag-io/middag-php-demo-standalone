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
use PHPUnit\Framework\Attributes\CoversNothing;
use xmldb_field;
use xmldb_index;
use xmldb_table;

/**
 * The failure table of the help desk carries the columns the adapter's failure
 * transport reads (MDL-027 item 28): `availableat` after `timecreated`, with a
 * non-unique index, on a fresh install and after the upgrade step, which a
 * second run leaves unchanged.
 *
 * Runs in Moodle's PHPUnit against the installed plugin, never in the root suite.
 *
 * @internal
 */
#[CoversNothing]
final class FailureTableTest extends advanced_testcase
{
    private const string TABLE = 'local_middaghelpdesk_failed';

    public function testTheFailureTableHasTheAvailableatColumnAndIndex(): void
    {
        $this->assertSchema();
    }

    public function testTheUpgradeStepAddsThemAndASecondRunChangesNothing(): void
    {
        global $CFG, $DB;

        require_once $CFG->libdir . '/upgradelib.php';

        require_once $CFG->dirroot . '/local/middaghelpdesk/db/upgrade.php';

        $this->resetAfterTest();
        $dbman = $DB->get_manager();
        $table = new xmldb_table(self::TABLE);

        // The table as the first release created it.
        $dbman->drop_index($table, new xmldb_index('availableat', XMLDB_INDEX_NOTUNIQUE, ['availableat']));
        $dbman->drop_field($table, new xmldb_field('availableat'));
        self::assertFalse($dbman->field_exists(self::TABLE, 'availableat'));

        // Run as Moodle runs it: from the installed version before the step,
        // which the savepoint then moves forward.
        set_config('version', 2026120700, 'local_middaghelpdesk');
        self::assertTrue(xmldb_local_middaghelpdesk_upgrade(2026120700));
        $this->assertSchema();
        self::assertSame('2026120800', (string) get_config('local_middaghelpdesk', 'version'));

        set_config('version', 2026120700, 'local_middaghelpdesk');
        self::assertTrue(xmldb_local_middaghelpdesk_upgrade(2026120700));
        $this->assertSchema();
    }

    private function assertSchema(): void
    {
        global $DB;

        $dbman = $DB->get_manager();
        $columns = $DB->get_columns(self::TABLE);

        self::assertArrayHasKey('availableat', $columns);
        self::assertTrue($columns['availableat']->not_null);
        self::assertSame('0', (string) $columns['availableat']->default_value);
        self::assertSame(['id', 'body', 'headers', 'transport', 'timecreated', 'availableat'], array_keys($columns));
        self::assertTrue($dbman->index_exists(new xmldb_table(self::TABLE), new xmldb_index('availableat', XMLDB_INDEX_NOTUNIQUE, ['availableat'])));
    }
}
