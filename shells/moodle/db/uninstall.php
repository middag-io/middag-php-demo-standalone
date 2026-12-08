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
 * The files the help desk keeps in its moodledata folder, deleted before
 * Moodle drops the tables that name them: each attachment upload
 * (`attachments/<token>.bin`) and the summary file of each ticket
 * (`tickets/<id>/summary.txt`), which quotes its subject. It boots no kernel.
 */

use Middag\Demo\Helpdesk\Entity\Attachment;
use Middag\Demo\Helpdesk\Notification\TicketCreatedNotifier;
use Middag\Demo\Helpdesk\Shell\Moodle\Kernel;
use Middag\Moodle\Filesystem\MoodledataFilesystem;

defined('MOODLE_INTERNAL') || die();

require_once __DIR__ . '/../vendor/autoload.php';

/**
 * Deletes the plugin's files before Moodle drops its tables; a file it
 * cannot delete stops the uninstall while the table that names it is there.
 */
function xmldb_local_middaghelpdesk_uninstall(): bool
{
    global $DB;

    $paths = [];

    foreach ($DB->get_fieldset_select('local_middaghelpdesk_attachments', 'token', '1 = 1') as $token) {
        if (is_string($token) && preg_match(Attachment::TOKEN_PATTERN, $token) === 1) {
            $paths[] = (new Attachment(null, 0, 0, $token, '', '', 0))->path();
        }
    }

    foreach ($DB->get_fieldset_select('local_middaghelpdesk_tickets', 'id', '1 = 1') as $id) {
        $paths[] = sprintf(TicketCreatedNotifier::SUMMARY_PATH, (int) $id);
    }

    $files = new MoodledataFilesystem(Kernel::COMPONENT);

    foreach ($paths as $path) {
        if ($files->exists($path)) {
            $files->delete($path);
        }
    }

    return true;
}
