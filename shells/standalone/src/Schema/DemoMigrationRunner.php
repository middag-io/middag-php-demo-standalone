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
use Middag\Framework\Database\Schema\MigrationRunner;
use Middag\Framework\Database\Schema\MysqlVersionTracker;
use Middag\Framework\Database\Schema\SchemaBuilder;
use Middag\Framework\Database\Schema\SqliteSchemaBuilderAdapter;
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
    public const int VERSION = 2026111604;

    /**
     * 2026111600: tickets carry a UUID v7 `ref`. New tables (tags, the ticket-tag
     * pivot) come from install(); an existing helpdesk_tickets table gains the column.
     *
     * 2026111601: users carry their capabilities. An existing standalone_users table
     * gains the column; the user seed then writes each seeded user's set.
     *
     * 2026111602: attachments carry their uploader. An existing helpdesk_attachments
     * table gains the column; older rows keep 0, so their pending uploads match
     * no user and can no longer be attached.
     *
     * 2026111603: tickets carry the time of their SLA escalation. An existing
     * helpdesk_tickets table gains the column; older rows stay unmarked, so the
     * next sweep escalates a breached ticket once more and marks it.
     *
     * 2026111604: tickets carry a separate mark for the escalation of a breached
     * SLA, so a ticket escalated on creation is still escalated once when its
     * SLA breaches. An existing helpdesk_tickets table gains the column; older
     * rows stay unmarked.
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
        return new self(self::schema(), new SqliteSchemaBuilderAdapter($connection), new MysqlVersionTracker($connection, 'helpdesk'));
    }

    /**
     * Install the missing tables, apply the upgrades and record the version.
     *
     * @return int the version installed before
     */
    public function migrate(): int
    {
        $old = $this->getInstalledVersion();
        $this->install();
        $this->upgrade($old);
        $this->setInstalledVersion(self::VERSION);

        return $old;
    }

    protected function onUpgrade(int $oldVersion): void
    {
        if ($oldVersion < 2026111600 && $this->adapter->tableExists('helpdesk_tickets') && !$this->adapter->columnExists('helpdesk_tickets', 'ref')) {
            $this->adapter->addColumn('helpdesk_tickets', ['name' => 'ref', 'type' => 'varchar', 'length' => 36, 'notnull' => false]);
        }

        if ($oldVersion < 2026111601 && $this->adapter->tableExists('standalone_users') && !$this->adapter->columnExists('standalone_users', 'capabilities')) {
            $this->adapter->addColumn('standalone_users', ['name' => 'capabilities', 'type' => 'varchar', 'length' => 255, 'notnull' => true, 'default' => '']);
        }

        if ($oldVersion < 2026111602 && $this->adapter->tableExists('helpdesk_attachments') && !$this->adapter->columnExists('helpdesk_attachments', 'user_id')) {
            $this->adapter->addColumn('helpdesk_attachments', ['name' => 'user_id', 'type' => 'bigint', 'notnull' => true, 'default' => 0]);
        }

        if ($oldVersion < 2026111603 && $this->adapter->tableExists('helpdesk_tickets') && !$this->adapter->columnExists('helpdesk_tickets', 'escalated_at')) {
            $this->adapter->addColumn('helpdesk_tickets', ['name' => 'escalated_at', 'type' => 'bigint', 'notnull' => false]);
        }

        if ($oldVersion < 2026111604 && $this->adapter->tableExists('helpdesk_tickets') && !$this->adapter->columnExists('helpdesk_tickets', 'sla_breached_at')) {
            $this->adapter->addColumn('helpdesk_tickets', ['name' => 'sla_breached_at', 'type' => 'bigint', 'notnull' => false]);
        }
    }
}
