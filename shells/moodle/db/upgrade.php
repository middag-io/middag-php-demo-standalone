<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 MIDDAG

declare(strict_types=1);

/*
 * The schema steps of a version bump, through Moodle's DDL manager. It boots
 * no kernel (MDL-026).
 */

defined('MOODLE_INTERNAL') || die();

/**
 * Runs the upgrade steps newer than the installed version.
 *
 * @param int $oldversion the version installed before this upgrade
 */
function xmldb_local_middaghelpdesk_upgrade(int $oldversion): bool
{
    global $DB;

    $dbman = $DB->get_manager();

    if ($oldversion < 2026120800) {
        // The failure transport reads a row from its availableat time on
        // (MDL-027 item 28): failed:show and failed:retry need the column.
        $table = new xmldb_table('local_middaghelpdesk_failed');
        $field = new xmldb_field('availableat', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'timecreated');

        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        $index = new xmldb_index('availableat', XMLDB_INDEX_NOTUNIQUE, ['availableat']);

        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }

        upgrade_plugin_savepoint(true, 2026120800, 'local', 'middaghelpdesk');
    }

    return true;
}
