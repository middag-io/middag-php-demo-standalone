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

use Middag\Demo\Helpdesk\Shell\WordPress\Kernel;
use Middag\Demo\Helpdesk\Shell\WordPress\Lifecycle\HelpdeskUninstall;
use Middag\WordPress\Database\WpTableNames;
use Middag\WordPress\Filesystem\WpPrivateFilesystem;
use Middag\WordPress\Runtime\WpPrivateDirectory;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use wpdb;

/**
 * The attachment files on uninstall: the library keeps the protected store
 * (WP-011), so the plugin's onUninstall() deletes the files its attachments
 * table names, before the table goes, and leaves any other file of the store.
 *
 * @internal
 */
#[CoversNothing]
final class AttachmentUninstallTest extends TestCase
{
    #[Test]
    public function uninstallDeletesTheFilesTheAttachmentsTableNamesAndNoOther(): void
    {
        $store = $this->store();
        $ours = bin2hex(random_bytes(16));
        $other = bin2hex(random_bytes(16));
        $store->write('attachments/' . $ours . '.bin', 'listed');
        $store->write('attachments/' . $other . '.bin', 'not listed');

        $id = $this->insertRow($ours);

        try {
            HelpdeskUninstall::deleteAttachments();

            self::assertFalse($store->exists('attachments/' . $ours . '.bin'), 'the file a row names is deleted');
            self::assertTrue($store->exists('attachments/' . $other . '.bin'), 'a file no row names stays');
        } finally {
            $this->wpdb()->delete($this->table(), ['id' => $id]);
            $store->delete('attachments/' . $ours . '.bin');
            $store->delete('attachments/' . $other . '.bin');
        }
    }

    private function store(): WpPrivateFilesystem
    {
        $pluginFile = Kernel::pluginFile();

        return new WpPrivateFilesystem(WpPrivateDirectory::pluginSlug($pluginFile), null, \dirname($pluginFile));
    }

    private function insertRow(string $token): int
    {
        $wpdb = $this->wpdb();
        self::assertNotFalse($wpdb->insert($this->table(), [
            'ticket_id' => 1,
            'user_id' => 1,
            'token' => $token,
            'name' => 'uninstall-proof.txt',
            'type' => 'text/plain',
            'size' => 6,
            'status' => 'attached',
            'created_at' => time(),
        ]), $wpdb->last_error);

        return (int) $wpdb->insert_id;
    }

    private function table(): string
    {
        return (new WpTableNames($this->wpdb(), Kernel::TABLE_PREFIX))->physical('attachments');
    }

    private function wpdb(): wpdb
    {
        global $wpdb;
        self::assertInstanceOf(wpdb::class, $wpdb);

        return $wpdb;
    }
}
