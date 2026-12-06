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

use Middag\Demo\Helpdesk\Entity\SlaPolicy;
use Middag\Framework\Database\Attribute\Column;
use Middag\Framework\Database\Attribute\Index;
use Middag\Framework\Database\Attribute\Table;
use Symfony\Component\DependencyInjection\Attribute\Exclude;

/**
 * Schema descriptor for the Data-Mapper `helpdesk_sla_policies` table (help-desk demo).
 *
 * Read-mostly config joined into ticket dashboards. Reached via
 * {@see SlaPolicy} + mapper + repository.
 */
#[Exclude]
#[Table('helpdesk_sla_policies')]
#[Column('id', 'bigint', notnull: true, sequence: true)]
#[Column('name', 'varchar', length: 80, notnull: true)]
#[Column('priority', 'varchar', length: 20, notnull: true, default: 'normal')]
#[Column('response_minutes', 'bigint', notnull: true, default: 60)]
#[Column('resolution_minutes', 'bigint', notnull: true, default: 1440)]
#[Column('created_at', 'bigint', notnull: true, default: 0)]
#[Index('idx_helpdesk_sla_priority', ['priority'])]
final class SlaPoliciesTable {}
