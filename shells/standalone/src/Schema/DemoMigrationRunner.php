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

namespace Middag\Demo\Helpdesk\Shell\Standalone\Schema;

use Middag\Demo\Helpdesk\Schema\AgentsTable;
use Middag\Demo\Helpdesk\Schema\AttachmentsTable;
use Middag\Demo\Helpdesk\Schema\CommentsTable;
use Middag\Demo\Helpdesk\Schema\CustomersTable;
use Middag\Demo\Helpdesk\Schema\SlaPoliciesTable;
use Middag\Demo\Helpdesk\Schema\TagsTable;
use Middag\Demo\Helpdesk\Schema\TicketsTable;
use Middag\Demo\Helpdesk\Schema\TicketTagsTable;
use Middag\Framework\Database\Contract\ConnectionInterface;
use Middag\Framework\Database\Contract\SchemaBuilderAdapterInterface;
use Middag\Framework\Database\Contract\VersionTrackerInterface;
use Middag\Framework\Database\Schema\MigrationRunner;
use Middag\Framework\Database\Schema\MysqlVersionTracker;
use Middag\Framework\Database\Schema\SchemaBuilder;
use Middag\Framework\Database\Schema\SqliteSchemaBuilderAdapter;
use RuntimeException;
use Symfony\Component\DependencyInjection\Attribute\Exclude;

/**
 * Concrete MigrationRunner for the demo — the framework ships only a MySQL one,
 * and the abstract base must be subclassed.
 *
 * The base wires a SchemaBuilder + SchemaBuilderAdapterInterface +
 * VersionTrackerInterface and provides install() (create missing tables),
 * upgrade(int $old) (add missing columns) and integer version tracking.
 * onUpgrade() is the seam for data migrations beyond additive diffs.
 */
#[Exclude]
final class DemoMigrationRunner extends MigrationRunner
{
    /** The `#[Table]` descriptors the standalone app installs: the domain tables and the credential store. */
    public const array TABLES = [
        AgentsTable::class,
        AttachmentsTable::class,
        CommentsTable::class,
        CustomersTable::class,
        SlaPoliciesTable::class,
        TagsTable::class,
        TicketTagsTable::class,
        TicketsTable::class,
        UserTable::class,
    ];

    /** Bump when a descriptor changes in a way upgrade() should apply. */
    public const int VERSION = 2026120700;

    /** The domain tables whose name lost the `helpdesk_` prefix in 2026120700. */
    private const array LEGACY_TABLES = ['agents', 'attachments', 'comments', 'customers', 'sla_policies', 'tags', 'ticket_tags', 'tickets'];

    /**
     * @param null|ConnectionInterface $connection the connection the tables of
     *                                             2026120700 are renamed on;
     *                                             without one, no table is renamed
     */
    public function __construct(
        SchemaBuilder $builder,
        SchemaBuilderAdapterInterface $adapter,
        VersionTrackerInterface $tracker,
        private readonly ?ConnectionInterface $connection = null,
    ) {
        parent::__construct($builder, $adapter, $tracker);
    }

    /**
     * 2026111600: tickets carry a UUID v7 `ref`. New tables (tags, the ticket-tag
     * pivot) come from install(); an existing tickets table gains the column.
     *
     * 2026111601: users carry their capabilities. An existing standalone_users table
     * gains the column; the user seed then writes each seeded user's set.
     *
     * 2026111602: attachments carry their uploader. An existing attachments
     * table gains the column; older rows keep 0, so their pending uploads match
     * no user and can no longer be attached.
     *
     * 2026111603: tickets carry the time of their SLA escalation. An existing
     * tickets table gains the column; older rows stay unmarked, so the
     * next sweep escalates a breached ticket once more and marks it.
     *
     * 2026111604: tickets carry a separate mark for the escalation of a breached
     * SLA, so a ticket escalated on creation is still escalated once when its
     * SLA breaches. An existing tickets table gains the column; older
     * rows stay unmarked.
     *
     * 2026120700: the domain tables lose the `helpdesk_` prefix (renamed before
     * install(), see renameLegacyTables()); tickets carry the user who opened them and the user of the
     * assigned agent, comments the user who wrote them and a deletion mark,
     * and agents their site user, so a host's privacy request finds a user's
     * rows. Existing tables gain the columns and their indexes; older rows keep
     * 0, which no user has. An existing comment body stays NOT NULL on SQLite,
     * which cannot relax a column: the standalone shell has no privacy request.
     */
    public static function schema(): SchemaBuilder
    {
        return (new SchemaBuilder())->loadFromClasses(self::TABLES);
    }

    /**
     * The runner over the standalone SQLite connection.
     */
    public static function forConnection(ConnectionInterface $connection): self
    {
        return new self(self::schema(), new SqliteSchemaBuilderAdapter($connection), new MysqlVersionTracker($connection, 'helpdesk'), $connection);
    }

    /**
     * Install the missing tables, apply the upgrades and record the version.
     *
     * @return int the version installed before
     */
    public function migrate(): int
    {
        $old = $this->getInstalledVersion();

        if ($old < 2026120700) {
            $this->renameLegacyTables();
        }

        $this->install();
        $this->upgrade($old);
        $this->setInstalledVersion(self::VERSION);

        return $old;
    }

    protected function onUpgrade(int $oldVersion): void
    {
        if ($oldVersion < 2026111600 && $this->adapter->tableExists('tickets') && !$this->adapter->columnExists('tickets', 'ref')) {
            $this->adapter->addColumn('tickets', ['name' => 'ref', 'type' => 'varchar', 'length' => 36, 'notnull' => false]);
        }

        if ($oldVersion < 2026111601 && $this->adapter->tableExists('standalone_users') && !$this->adapter->columnExists('standalone_users', 'capabilities')) {
            $this->adapter->addColumn('standalone_users', ['name' => 'capabilities', 'type' => 'varchar', 'length' => 255, 'notnull' => true, 'default' => '']);
        }

        if ($oldVersion < 2026111602 && $this->adapter->tableExists('attachments') && !$this->adapter->columnExists('attachments', 'user_id')) {
            $this->adapter->addColumn('attachments', ['name' => 'user_id', 'type' => 'bigint', 'notnull' => true, 'default' => 0]);
        }

        if ($oldVersion < 2026111603 && $this->adapter->tableExists('tickets') && !$this->adapter->columnExists('tickets', 'escalated_at')) {
            $this->adapter->addColumn('tickets', ['name' => 'escalated_at', 'type' => 'bigint', 'notnull' => false]);
        }

        if ($oldVersion < 2026111604 && $this->adapter->tableExists('tickets') && !$this->adapter->columnExists('tickets', 'sla_breached_at')) {
            $this->adapter->addColumn('tickets', ['name' => 'sla_breached_at', 'type' => 'bigint', 'notnull' => false]);
        }

        if ($oldVersion < 2026120700) {
            $this->addUserColumns();
        }
    }

    /**
     * 2026120700, before install(): the tables of demo 2.0.0-rc.3 or earlier
     * carry the `helpdesk_` prefix the logical names dropped. Rename each one
     * that exists while its new name does not, so install() finds the data
     * instead of creating an empty table beside it.
     */
    private function renameLegacyTables(): void
    {
        if (!$this->connection instanceof ConnectionInterface) {
            return;
        }

        foreach (self::LEGACY_TABLES as $table) {
            $legacy = 'helpdesk_' . $table;

            if (!$this->adapter->tableExists($legacy)) {
                continue;
            }

            // Both names: the data of one would be stranded, unreachable by
            // the user columns and a privacy request. Stop and let the owner merge.
            if ($this->adapter->tableExists($table)) {
                throw new RuntimeException(\sprintf('The database holds both %s and %s; merge the rows into %s and drop %s, then migrate again.', $legacy, $table, $table, $legacy));
            }

            $this->connection->execute(\sprintf('ALTER TABLE "%s" RENAME TO "%s"', $legacy, $table));
        }
    }

    /**
     * The 2026120700 columns and indexes, each only where the table exists and
     * the column is missing.
     */
    private function addUserColumns(): void
    {
        $columns = [
            'tickets' => [['user_id', true, 'idx_helpdesk_tickets_user'], ['assignee_user_id', true, 'idx_helpdesk_tickets_assignee_user']],
            'comments' => [['user_id', true, 'idx_helpdesk_comments_user'], ['deleted_at', false, null]],
            'agents' => [['user_id', true, 'idx_helpdesk_agents_user']],
        ];

        foreach ($columns as $table => $added) {
            if (!$this->adapter->tableExists($table)) {
                continue;
            }

            foreach ($added as [$column, $notnull, $index]) {
                if ($this->adapter->columnExists($table, $column)) {
                    continue;
                }

                $this->adapter->addColumn($table, $notnull
                    ? ['name' => $column, 'type' => 'bigint', 'notnull' => true, 'default' => 0]
                    : ['name' => $column, 'type' => 'bigint', 'notnull' => false]);

                if ($index !== null) {
                    $this->adapter->addIndex($table, ['name' => $index, 'fields' => [$column], 'unique' => false]);
                }
            }
        }
    }
}
