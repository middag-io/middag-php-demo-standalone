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

use Middag\Framework\Database\Attribute\Column;
use Middag\Framework\Database\Attribute\Index;
use Middag\Framework\Database\Attribute\Table;
use Symfony\Component\DependencyInjection\Attribute\Exclude;

/**
 * Schema descriptor for the static-login `standalone_users` table.
 *
 * The user store belongs to the standalone shell: on a host the host owns the
 * users, so the framework ships no user table. Same descriptor format as
 * demo_tasks.php (consumed by SchemaBuilder::loadFromDirectory()).
 */
#[Exclude]
#[Table('standalone_users')]
#[Column('id', 'bigint', notnull: true, sequence: true)]
#[Column('email', 'varchar', length: 190, notnull: true)]
#[Column('name', 'varchar', length: 190, notnull: true)]
#[Column('password_hash', 'varchar', length: 255, notnull: true)]
#[Column('created_at', 'bigint', notnull: true, default: 0)]
#[Column('capabilities', 'varchar', length: 255, notnull: true, default: '')]
#[Index('idx_standalone_users_email', ['email'], unique: true)]
final class UserTable {}
