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
use Middag\Demo\Helpdesk\Notification\TicketCreatedNotifier;
use Middag\Demo\Helpdesk\Shell\Moodle\Kernel;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * The uninstall step of the Moodle shell (db/uninstall.php): before Moodle
 * drops the tables, it deletes the attachment uploads and the ticket
 * summaries the tables name from the plugin's moodledata folder, and leaves
 * any other file of the folder.
 *
 * Runs in Moodle's PHPUnit against the installed plugin, never in the root suite.
 *
 * @internal
 */
#[CoversNothing]
final class UninstallTest extends advanced_testcase
{
    private const string PREFIX = 'local_middaghelpdesk_';

    public function testTheUninstallDeletesTheFilesTheTablesNameAndLeavesTheOthers(): void
    {
        global $CFG, $DB;

        require_once $CFG->dirroot . '/local/middaghelpdesk/db/uninstall.php';

        $this->resetAfterTest();
        $token = str_repeat('b', 32);
        $ticket = (int) $DB->insert_record(self::PREFIX . 'tickets', ['subject' => 'Printer jam', 'body' => 'The tray', 'status' => 'new', 'priority' => 'normal', 'channel' => 'web', 'customer_id' => 1, 'user_id' => 2, 'created_at' => 1]);
        $DB->insert_record(self::PREFIX . 'attachments', ['ticket_id' => $ticket, 'user_id' => 2, 'token' => $token, 'name' => 'jam.txt', 'type' => 'text/plain', 'size' => 3, 'status' => 'attached', 'created_at' => 1]);

        $upload = 'attachments/' . $token . '.bin';
        $summary = sprintf(TicketCreatedNotifier::SUMMARY_PATH, $ticket);
        $other = 'attachments/not-named-by-a-row.txt';
        foreach ([$upload, $summary, $other] as $path) {
            $this->write($path);
        }

        self::assertTrue(xmldb_local_middaghelpdesk_uninstall());

        self::assertFalse($this->exists($upload), 'the upload goes');
        self::assertFalse($this->exists($summary), 'the summary, which quotes the subject, goes');
        self::assertTrue($this->exists($other), 'a file no table names stays');
    }

    public function testTheUninstallOfAnEmptyHelpDeskDeletesNothing(): void
    {
        global $CFG;

        require_once $CFG->dirroot . '/local/middaghelpdesk/db/uninstall.php';

        $this->resetAfterTest();
        $this->write('attachments/kept.txt');

        self::assertTrue(xmldb_local_middaghelpdesk_uninstall());
        self::assertTrue($this->exists('attachments/kept.txt'));
    }

    private function write(string $path): void
    {
        global $CFG;

        $full = $CFG->dataroot . '/' . Kernel::COMPONENT . '/' . $path;
        make_writable_directory(\dirname($full));
        file_put_contents($full, 'x');
    }

    private function exists(string $path): bool
    {
        global $CFG;

        return is_file($CFG->dataroot . '/' . Kernel::COMPONENT . '/' . $path);
    }
}
