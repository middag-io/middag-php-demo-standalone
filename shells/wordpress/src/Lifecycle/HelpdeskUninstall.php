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
use Middag\Demo\Helpdesk\Shell\WordPress\Kernel;
use Middag\Framework\Database\Schema\SchemaBuilder;
use Middag\WordPress\Database\Schema\WpDbDeltaSchemaBuilderAdapter;
use Middag\WordPress\Database\WpTableNames;
use Middag\WordPress\Filesystem\WpPrivateFilesystem;
use Middag\WordPress\Http\Session\WpSessionStorage;
use Middag\WordPress\Runtime\WpPrivateDirectory;
use Middag\WordPress\Support\GlobalsSupport;
use Symfony\Component\DependencyInjection\Attribute\Exclude;

/**
 * The plugin's data on uninstall (WP-011, lifecycle). Kernel::onUninstall()
 * runs it on every site of the network (the one site of a single install),
 * after the adapter removed the messenger's table, actions and options:
 *
 * - the attachment files go first, while their table still names them: the
 *   library keeps the protected store, which holds the plugin's data, so the
 *   plugin deletes each file it wrote through the store's delete(), which
 *   follows no symbolic link; a file that cannot be deleted stops the
 *   uninstall before the table that names it is dropped;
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

    public static function deleteAttachments(): void
    {
        $wpdb = GlobalsSupport::wpdb() ?? throw new LogicException('The uninstall of the help desk needs the global $wpdb.');
        $table = (new WpTableNames($wpdb, Kernel::TABLE_PREFIX))->physical('attachments');

        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) !== $table) {
            return;
        }

        /** @var list<string> $tokens */
        $tokens = $wpdb->get_col("SELECT token FROM {$table}");
        $tokens = array_values(array_filter($tokens, static fn (string $token): bool => preg_match(Attachment::TOKEN_PATTERN, $token) === 1));

        if ($tokens === []) {
            return;
        }

        $pluginFile = Kernel::pluginFile();
        $store = new WpPrivateFilesystem(WpPrivateDirectory::pluginSlug($pluginFile), null, \dirname($pluginFile));

        foreach ($tokens as $token) {
            $store->delete((new Attachment(null, 0, 0, $token, '', '', 0))->path());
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
}
