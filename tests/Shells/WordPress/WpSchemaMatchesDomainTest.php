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
use Middag\Framework\Database\Schema\SchemaBuilder;
use Middag\WordPress\Database\Schema\Conformance\PluginSchemaConformanceTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * The WordPress schema of the help desk against the domain schema, on the
 * site's real database, through the adapter's conformance case (WP-012, rule
 * 46): the tables the shell hands the adapter (Kernel::SCHEMA) declare every
 * table and column of the domain's #[Table] classes, installing creates each
 * table with its columns and keys under the site prefix and a plugin prefix,
 * a second dbDelta() reports no change, an added column is added by the
 * upgrade, a changed type is refused, and two plugin prefixes never touch each
 * other's tables.
 *
 * The case drops the tables of its prefix before and after each clause, so it
 * runs under its own plugin prefix, never the plugin's live tables.
 *
 * @internal
 */
#[CoversNothing]
final class WpSchemaMatchesDomainTest extends PluginSchemaConformanceTestCase
{
    protected function schemaClasses(): array
    {
        return Kernel::SCHEMA;
    }

    /**
     * Every table and column of domain/Schema, the domain's one schema source.
     */
    protected function domainColumns(): array
    {
        $classes = [];

        foreach (glob(\dirname(__DIR__, 3) . '/domain/Schema/*.php') ?: [] as $file) {
            $classes[] = 'Middag\Demo\Helpdesk\Schema\\' . basename($file, '.php');
        }

        $domain = (new SchemaBuilder())->loadFromClasses($classes);
        $columns = [];

        foreach ($domain->tables() as $table) {
            $columns[$table] = array_column($domain->columns($table), 'name');
        }

        return $columns;
    }

    protected function pluginPrefix(): string
    {
        return Kernel::TABLE_PREFIX . 'kit_';
    }
}
