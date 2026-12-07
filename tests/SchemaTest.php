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

namespace Middag\Demo\Helpdesk\Tests;

use Doctrine\DBAL\DriverManager;
use Middag\Demo\Helpdesk\Entity\Attachment as AttachmentEntity;
use Middag\Demo\Helpdesk\Persistence\Model\Attachment;
use Middag\Demo\Helpdesk\Persistence\Repository\AttachmentRepository;
use Middag\Demo\Helpdesk\Security\AccessCapability;
use Middag\Demo\Helpdesk\Security\SuperviseCapability;
use Middag\Demo\Helpdesk\Shell\Standalone\Persistence\UserRepository;
use Middag\Demo\Helpdesk\Shell\Standalone\Schema\DemoMigrationRunner;
use Middag\Demo\Helpdesk\Shell\Standalone\Seed\UserSeeder;
use Middag\Demo\Helpdesk\Tests\Support\DemoTestCase;
use Middag\Framework\Database\Contract\ConnectionAdapterInterface;
use Middag\Framework\Database\Schema\DbalSchemaBuilderAdapter;
use Middag\Framework\Database\Schema\MysqlVersionTracker;
use Middag\Framework\Database\Schema\SqliteSchemaBuilderAdapter;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;

/**
 * Schema + migrations: descriptor loading, the SQLite adapter (table/column
 * existence), the MigrationRunner + version tracking, and — when doctrine/dbal
 * is installed — the same descriptor targeting another engine via the DBAL adapter.
 *
 * @internal
 */
#[CoversNothing]
final class SchemaTest extends DemoTestCase
{
    #[Test]
    public function migrationRunnerInstallsTablesAndTracksVersion(): void
    {
        $builder = DemoMigrationRunner::schema();
        $connection = $this->service(ConnectionAdapterInterface::class);
        $adapter = new SqliteSchemaBuilderAdapter($connection);

        $runner = new DemoMigrationRunner($builder, $adapter, new MysqlVersionTracker($connection, 'demo_schema_test'));

        self::assertSame(0, $runner->getInstalledVersion());

        // setUp() already installed every table on this connection; install() is idempotent.
        $runner->install();
        $runner->setInstalledVersion(DemoMigrationRunner::VERSION);

        self::assertSame(DemoMigrationRunner::VERSION, $runner->getInstalledVersion());
        self::assertTrue($adapter->tableExists('tickets'));
        self::assertTrue($adapter->columnExists('tickets', 'priority'));
        self::assertFalse($adapter->columnExists('tickets', 'nonexistent_column'));
    }

    #[Test]
    public function upgradeGivesExistingAttachmentsAnUploaderThatMatchesNoUser(): void
    {
        $builder = DemoMigrationRunner::schema();
        $connection = $this->service(ConnectionAdapterInterface::class);
        $adapter = new SqliteSchemaBuilderAdapter($connection);

        // The attachments table as installed before the uploader column.
        $descriptor = $builder->all()['attachments'];
        $adapter->dropTable('attachments');
        $adapter->createTable([
            ...$descriptor,
            'columns' => array_values(array_filter($descriptor['columns'], static fn (array $c): bool => $c['name'] !== 'user_id')),
        ]);
        self::assertFalse($adapter->columnExists('attachments', 'user_id'));
        $token = str_repeat('a', 32);
        $connection->execute(
            'INSERT INTO attachments (ticket_id, token, name, type, size, status, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [1, $token, 'old.txt', 'text/plain', 3, AttachmentEntity::PENDING, time()],
        );

        (new DemoMigrationRunner($builder, $adapter, new MysqlVersionTracker($connection, 'demo_schema_test')))->upgrade(2026111601);

        self::assertTrue($adapter->columnExists('attachments', 'user_id'));
        self::assertSame(0, Attachment::query()->where('token', $token)->first()?->user_id);
        self::assertNull($this->service(AttachmentRepository::class)->findPending(1, 1, $token), 'a pending upload from before the column has no owner');
    }

    #[Test]
    public function aDatabaseOfDemoRc3KeepsItsRowsUnderTheNamesWithoutPrefixAndGainsTheUserColumns(): void
    {
        $builder = DemoMigrationRunner::schema();
        $connection = $this->service(ConnectionAdapterInterface::class);
        $adapter = new SqliteSchemaBuilderAdapter($connection);

        // The tables as demo 2.0.0-rc.3 left them: the helpdesk_ prefix and no
        // user columns.
        $legacyColumns = ['tickets' => ['user_id', 'assignee_user_id'], 'comments' => ['user_id', 'deleted_at'], 'agents' => ['user_id']];
        foreach ($legacyColumns as $table => $dropped) {
            $descriptor = $builder->all()[$table];
            $adapter->dropTable($table);
            $adapter->createTable([
                ...$descriptor,
                'name' => 'helpdesk_' . $table,
                'columns' => array_values(array_filter($descriptor['columns'], static fn (array $c): bool => !\in_array($c['name'], $dropped, true))),
                'indexes' => [],
            ]);
        }
        $connection->execute('INSERT INTO helpdesk_tickets (subject, status, priority, channel, customer_id, created_at) VALUES (?, ?, ?, ?, ?, ?)', ['Kept', 'open', 'normal', 'web', 1, 1]);
        $connection->execute('INSERT INTO helpdesk_comments (ticket_id, author, body, is_internal, created_at) VALUES (?, ?, ?, ?, ?)', [1, 'Ana', 'Kept too', 0, 1]);
        (new MysqlVersionTracker($connection, 'helpdesk'))->setVersion(2026111604);

        DemoMigrationRunner::forConnection($connection)->migrate();

        foreach ($legacyColumns as $table => $added) {
            self::assertFalse($adapter->tableExists('helpdesk_' . $table), 'helpdesk_' . $table . ' is renamed');
            self::assertTrue($adapter->tableExists($table));
            foreach ($added as $column) {
                self::assertTrue($adapter->columnExists($table, $column), $table . '.' . $column);
            }
        }
        self::assertTrue($adapter->indexExistsOnColumns('tickets', ['user_id']));
        self::assertTrue($adapter->indexExistsOnColumns('comments', ['user_id']));
        self::assertSame(['subject' => 'Kept', 'user_id' => 0, 'assignee_user_id' => 0], $connection->fetch('SELECT subject, user_id, assignee_user_id FROM tickets'));
        self::assertSame(['body' => 'Kept too', 'user_id' => 0, 'deleted_at' => null], $connection->fetch('SELECT body, user_id, deleted_at FROM comments'));
        self::assertSame(DemoMigrationRunner::VERSION, (new MysqlVersionTracker($connection, 'helpdesk'))->getVersion());
    }

    #[Test]
    public function installOnADatabaseFromAnOlderSchemaUpgradesItAndIsIdempotent(): void
    {
        $builder = DemoMigrationRunner::schema();
        $connection = $this->service(ConnectionAdapterInterface::class);
        $adapter = new SqliteSchemaBuilderAdapter($connection);

        // A database as an older release left it: no capabilities on the users,
        // no uploader and no indexes on the attachments, a supervisor without
        // its capability.
        foreach (['standalone_users' => 'capabilities', 'attachments' => 'user_id'] as $table => $column) {
            $descriptor = $builder->all()[$table];
            $adapter->dropTable($table);
            $adapter->createTable([
                ...$descriptor,
                'columns' => array_values(array_filter($descriptor['columns'], static fn (array $c): bool => $c['name'] !== $column)),
                'indexes' => $table === 'attachments' ? [] : $descriptor['indexes'],
            ]);
        }
        self::assertFalse($adapter->indexExistsOnColumns('attachments', ['token']));
        $connection->execute(
            'INSERT INTO standalone_users (email, name, password_hash, created_at) VALUES (?, ?, ?, ?)',
            [UserSeeder::SUPERVISOR_EMAIL, 'Demo User', 'old-hash', time()],
        );
        $tracker = new MysqlVersionTracker($connection, 'helpdesk');
        $tracker->setVersion(2026111600);

        self::assertSame(0, $this->console('install:db')[0]);
        self::assertSame(0, $this->console('install:db')[0]);
        $this->service(UserSeeder::class)->seed();

        self::assertTrue($adapter->columnExists('standalone_users', 'capabilities'));
        self::assertTrue($adapter->columnExists('attachments', 'user_id'));
        self::assertTrue($adapter->indexExistsOnColumns('attachments', ['token']), 'the upgrade adds the descriptor indexes an existing table lacks');
        self::assertTrue($adapter->indexExistsOnColumns('attachments', ['ticket_id']));
        self::assertSame(DemoMigrationRunner::VERSION, $tracker->getVersion());
        $users = $this->service(UserRepository::class);
        self::assertSame([AccessCapability::KEY, SuperviseCapability::KEY], $users->findByEmail(UserSeeder::SUPERVISOR_EMAIL)?->capabilities);
        self::assertSame('old-hash', $users->findByEmail(UserSeeder::SUPERVISOR_EMAIL)?->passwordHash, 'an existing user keeps its password');
        self::assertCount(3, $users->findAll());
    }

    #[Test]
    public function schemaBuilderLoadsDescriptors(): void
    {
        $builder = DemoMigrationRunner::schema();

        self::assertContains('tickets', $builder->tables());
        $columns = array_column($builder->columns('tickets'), 'name');
        self::assertContains('subject', $columns);
        self::assertContains('status', $columns);
        self::assertContains('due_at', $columns);
    }

    #[Test]
    public function dbalAdapterTargetsAnotherEngineFromTheSameDescriptor(): void
    {
        if (!class_exists(DriverManager::class)) {
            self::markTestSkipped('doctrine/dbal not installed (optional multi-engine proof — composer require --dev doctrine/dbal:^4.0)');
        }

        $dbal = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $adapter = new DbalSchemaBuilderAdapter($dbal);

        $adapter->createTable([
            'name' => 'dbal_demo',
            'columns' => [
                ['name' => 'id', 'type' => 'bigint', 'sequence' => true],
                ['name' => 'title', 'type' => 'varchar', 'length' => 120, 'notnull' => true],
            ],
            'indexes' => [['name' => 'idx_dbal_title', 'fields' => ['title']]],
        ]);

        self::assertTrue($adapter->tableExists('dbal_demo'));
        self::assertTrue($adapter->columnExists('dbal_demo', 'title'));
    }
}
