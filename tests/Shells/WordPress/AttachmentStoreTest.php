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
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use wpdb;

/**
 * Attachments on WordPress over real HTTP: an upload through the plugin's
 * admin page lands in the adapter's protected store as
 * attachments/<token>.bin (the store refuses a name without an extension),
 * the upload token attaches it, and the download route answers the bytes
 * under the original name.
 *
 * @internal
 */
#[CoversNothing]
final class AttachmentStoreTest extends TestCase
{
    private const string TICKET = '2';

    #[Test]
    public function anUploadIsStoredAttachedAndDownloaded(): void
    {
        $browser = SiteBrowser::open();

        if (!$browser instanceof SiteBrowser) {
            self::markTestSkipped('Serve the site at WORDPRESS_URL and set DEMO_USER_PASSWORD.');
        }

        $browser->signIn('demo@example.com');
        $nonce = ['X-CSRF-Token: ' . $browser->pageNonce()];
        $name = 'notes-' . bin2hex(random_bytes(4)) . '.txt';
        $contents = "Attachment proof for {$name}\n";

        $upload = $browser->upload($this->admin('/tickets/' . self::TICKET . '/attachments/upload'), $name, $contents, [], $nonce);
        self::assertSame(303, $upload['status'], $upload['body']);
        self::assertSame(1, preg_match('/token=([0-9a-f]{32})/', $upload['location'], $match), 'the form comes back with the upload token');
        $token = $match[1];

        $stored = glob($this->uploads() . '/middaglib-private/*/attachments/' . $token . '.bin') ?: [];
        self::assertCount(1, $stored, 'the protected store holds attachments/<token>.bin');
        self::assertSame($contents, file_get_contents($stored[0]));

        $attach = $browser->request('POST', $this->admin('/tickets/' . self::TICKET . '/attachments'), ['file[uploadToken]' => $token, 'file[name]' => $name], $nonce);
        self::assertSame(303, $attach['status'], $attach['body']);

        $id = $this->attachmentId($token);
        $download = $browser->request('GET', $this->admin('/tickets/' . self::TICKET . '/attachments/' . $id));
        self::assertSame(200, $download['status'], $download['body']);
        self::assertSame($contents, $download['body']);
    }

    private function admin(string $path): string
    {
        return '/wp-admin/admin.php?page=' . Kernel::COMPONENT . '&route=' . rawurlencode($path);
    }

    private function uploads(): string
    {
        $uploads = wp_upload_dir(null, false);

        return (string) $uploads['basedir'];
    }

    private function attachmentId(string $token): int
    {
        $wpdb = $GLOBALS['wpdb'] ?? null;
        self::assertInstanceOf(wpdb::class, $wpdb);
        $row = $wpdb->get_row($wpdb->prepare("SELECT id, status FROM {$wpdb->prefix}" . Kernel::TABLE_PREFIX . 'attachments WHERE token = %s', $token), ARRAY_A);
        self::assertIsArray($row);
        self::assertSame('attached', $row['status']);

        return (int) $row['id'];
    }
}
