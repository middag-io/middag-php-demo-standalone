<?php

// SPDX-License-Identifier: GPL-2.0-or-later
// SPDX-FileCopyrightText: 2026 MIDDAG

declare(strict_types=1);

/**
 * middag-io/demo-helpdesk-wordpress — the MIDDAG help desk as a WordPress plugin.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     GPL-2.0-or-later
 */

namespace Middag\Demo\Helpdesk\Shell\WordPress\Lifecycle;

use LogicException;
use Middag\Demo\Helpdesk\Entity\Attachment;
use Middag\Demo\Helpdesk\Notification\TicketCreatedNotifier;
use Middag\Demo\Helpdesk\Shell\WordPress\Kernel;
use Middag\Framework\Database\Schema\SchemaBuilder;
use Middag\WordPress\Database\Schema\WpDbDeltaSchemaBuilderAdapter;
use Middag\WordPress\Database\WpTableNames;
use Middag\WordPress\Http\Session\WpSessionStorage;
use Middag\WordPress\Support\GlobalsSupport;
use Symfony\Component\DependencyInjection\Attribute\Exclude;
use wpdb;

/**
 * The plugin's data on uninstall (WP-011, lifecycle). Kernel::onUninstall()
 * runs it on every site of the network (the one site of a single install),
 * after the adapter removed the messenger's table, actions and options:
 *
 * - the files go first, while the tables still name them: each attachment
 *   and the summary file of each ticket. The library keeps the protected
 *   store, which holds the plugin's data, so the plugin deletes each file it
 *   wrote through the store's delete(), which follows no symbolic link, in
 *   the store the kernel's options name; a file that cannot be deleted stops
 *   the uninstall before the table that names it is dropped;
 * - the tables of domain/Schema go through the adapter's schema adapter, whose
 *   dropTable() exists for an uninstall, and the schema version goes with
 *   them, so a reinstall installs the schema again;
 * - the session rows go, which the adapter leaves to the plugin (WP-013): the
 *   user meta rows of the plugin's logged-in sessions (the user meta table
 *   belongs to the network; the delete finds nothing on the next site) and
 *   the transients of its anonymous sessions on the site.
 *
 * Plain objects only: no container.
 */
#[Exclude]
final class HelpdeskUninstall
{
    private function __construct() {}

    public static function deleteFiles(): void
    {
        $wpdb = GlobalsSupport::wpdb() ?? throw new LogicException('The uninstall of the help desk needs the global $wpdb.');
        $tables = new WpTableNames($wpdb, Kernel::TABLE_PREFIX);
        $paths = [];

        foreach (self::column($wpdb, $tables->physical('attachments'), 'token') as $token) {
            if (preg_match(Attachment::TOKEN_PATTERN, $token) === 1) {
                $paths[] = (new Attachment(null, 0, 0, $token, '', '', 0))->path();
            }
        }

        // The summary file each new ticket left, which quotes its subject.
        foreach (self::column($wpdb, $tables->physical('tickets'), 'id') as $id) {
            if (ctype_digit($id)) {
                $paths[] = \sprintf(TicketCreatedNotifier::SUMMARY_PATH, (int) $id);
            }
        }

        if ($paths === []) {
            return;
        }

        $store = Kernel::privateStore();

        foreach ($paths as $path) {
            $store->delete($path);
        }
    }

    public static function dropTables(): void
    {
        $wpdb = GlobalsSupport::wpdb() ?? throw new LogicException('The uninstall of the help desk needs the global $wpdb.');
        $schema = (new SchemaBuilder())->loadFromClasses(Kernel::SCHEMA);
        $adapter = new WpDbDeltaSchemaBuilderAdapter($wpdb, new WpTableNames($wpdb, Kernel::TABLE_PREFIX), $schema);

        foreach ($schema->tables() as $table) {
            $adapter->dropTable($table);
        }

        delete_option(Kernel::TABLE_PREFIX . 'schema_version');
    }

    public static function dropSessions(): void
    {
        $wpdb = GlobalsSupport::wpdb() ?? throw new LogicException('The uninstall of the help desk needs the global $wpdb.');
        $hash = WpSessionStorage::componentHash(Kernel::COMPONENT);
        $transient = WpSessionStorage::TRANSIENT_PREFIX . $hash . '_';

        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s",
            $wpdb->esc_like(WpSessionStorage::META_PREFIX . $hash . '_') . '%',
        ));
        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
            $wpdb->esc_like('_transient_' . $transient) . '%',
            $wpdb->esc_like('_transient_timeout_' . $transient) . '%',
        ));
    }

    /**
     * The values of one column of a plugin table, none when the table is gone.
     *
     * @return list<string>
     */
    private static function column(wpdb $wpdb, string $table, string $column): array
    {
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) !== $table) {
            return [];
        }

        return array_map(strval(...), $wpdb->get_col("SELECT {$column} FROM {$table}"));
    }
}
