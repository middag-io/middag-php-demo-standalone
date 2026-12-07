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

namespace Middag\Demo\Helpdesk\Schema;

use Middag\Demo\Helpdesk\Entity\Agent;
use Middag\Framework\Database\Attribute\Column;
use Middag\Framework\Database\Attribute\Index;
use Middag\Framework\Database\Attribute\Table;
use Symfony\Component\DependencyInjection\Attribute\Exclude;

/**
 * Schema descriptor for the Data-Mapper `agents` table (help-desk demo).
 *
 * A support agent. Reached the Doctrine-DataMapper way via
 * {@see Agent} + AgentMapper + AgentRepository.
 * `role` drives the capability gating (agent|supervisor|admin).
 */
#[Exclude]
#[Table('agents')]
#[Column('id', 'bigint', notnull: true, sequence: true)]
#[Column('name', 'varchar', length: 120, notnull: true)]
#[Column('email', 'varchar', length: 160, notnull: true)]
#[Column('role', 'varchar', length: 20, notnull: true, default: 'agent')]
#[Column('active', 'boolean', notnull: true, default: 1)]
#[Column('created_at', 'bigint', notnull: true, default: 0)]
#[Column('user_id', 'bigint', notnull: true, default: 0)]
#[Index('idx_helpdesk_agents_role', ['role'])]
#[Index('idx_helpdesk_agents_user', ['user_id'])]
final class AgentsTable {}
