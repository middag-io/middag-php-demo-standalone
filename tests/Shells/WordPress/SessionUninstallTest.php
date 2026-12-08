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
use Middag\WordPress\Http\Session\WpSessionStorage;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use wpdb;

/**
 * The plugin's session rows on uninstall (WP-013: the library leaves them to
 * the plugin's onUninstall()): the user meta rows of the plugin's logged-in
 * sessions and the transients of its anonymous ones go, and the rows of
 * another component stay.
 *
 * @internal
 */
#[CoversNothing]
final class SessionUninstallTest extends TestCase
{
    private const string OTHER = 'another-plugin';

    #[Test]
    public function uninstallRemovesThePluginsSessionsAndNoOtherComponents(): void
    {
        $ours = WpSessionStorage::metaKey(Kernel::COMPONENT, 'session-token');
        $theirs = WpSessionStorage::metaKey(self::OTHER, 'session-token');
        update_user_meta(1, $ours, '{"attributes":[]}');
        update_user_meta(1, $theirs, '{"attributes":[]}');
        set_transient(WpSessionStorage::transientName(Kernel::COMPONENT, 'anonymous-id'), '{"attributes":[]}', 3600);
        set_transient(WpSessionStorage::transientName(self::OTHER, 'anonymous-id'), '{"attributes":[]}', 3600);

        try {
            // The rows written here, beside any session of the site's own users.
            self::assertGreaterThanOrEqual(1, $this->metaRows(Kernel::COMPONENT));
            self::assertGreaterThanOrEqual(2, $this->transientRows(Kernel::COMPONENT), 'the transient and its timeout');

            HelpdeskUninstall::dropSessions();

            self::assertSame(0, $this->metaRows(Kernel::COMPONENT));
            self::assertSame(0, $this->transientRows(Kernel::COMPONENT));
            self::assertSame(1, $this->metaRows(self::OTHER), 'another component keeps its sessions');
            self::assertSame(2, $this->transientRows(self::OTHER));
        } finally {
            delete_user_meta(1, $theirs);
            delete_transient(WpSessionStorage::transientName(self::OTHER, 'anonymous-id'));
        }
    }

    private function metaRows(string $component): int
    {
        $wpdb = $this->wpdb();

        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->usermeta} WHERE meta_key LIKE %s",
            $wpdb->esc_like(WpSessionStorage::META_PREFIX . WpSessionStorage::componentHash($component) . '_') . '%',
        ));
    }

    private function transientRows(string $component): int
    {
        $wpdb = $this->wpdb();
        $name = WpSessionStorage::TRANSIENT_PREFIX . WpSessionStorage::componentHash($component) . '_';

        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
            $wpdb->esc_like('_transient_' . $name) . '%',
            $wpdb->esc_like('_transient_timeout_' . $name) . '%',
        ));
    }

    private function wpdb(): wpdb
    {
        $wpdb = $GLOBALS['wpdb'] ?? null;
        self::assertInstanceOf(wpdb::class, $wpdb);

        return $wpdb;
    }
}
