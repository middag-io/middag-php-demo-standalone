<?php

// SPDX-License-Identifier: GPL-2.0-or-later
// SPDX-FileCopyrightText: 2026 MIDDAG

declare(strict_types=1);

namespace Middag\Demo\Helpdesk\Shell\WordPress\Lifecycle;

use LogicException;
use Middag\Demo\Helpdesk\Shell\WordPress\Kernel;
use Middag\Framework\Database\Schema\SchemaBuilder;
use Middag\WordPress\Database\Schema\WpDbDeltaSchemaBuilderAdapter;
use Middag\WordPress\Database\WpTableNames;
use Middag\WordPress\Support\GlobalsSupport;
use Symfony\Component\DependencyInjection\Attribute\Exclude;

/**
 * The plugin's tables on uninstall (WP-011, lifecycle). Kernel::onUninstall()
 * runs it on every site of the network (the one site of a single install),
 * after the adapter removed the messenger's table, actions and options: the
 * tables of domain/Schema go through the adapter's schema adapter, whose
 * dropTable() exists for an uninstall, and the schema version goes with them,
 * so a reinstall installs the schema again. Plain objects only: no container.
 */
#[Exclude]
final class HelpdeskUninstall
{
    private function __construct() {}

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
}
