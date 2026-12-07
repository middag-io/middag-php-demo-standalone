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

use Middag\Demo\Helpdesk\Persistence\Repository\TicketRepository;
use Middag\Framework\Database\Attribute\Column;
use Middag\Framework\Database\Attribute\Index;
use Middag\Framework\Database\Attribute\Table;
use Symfony\Component\DependencyInjection\Attribute\Exclude;

/**
 * Schema descriptor for the Active-Record `tickets` table (help-desk demo).
 *
 * The central entity: a support ticket. Reached the Eloquent way via
 * {@see TicketRepository}. Relates to
 * customers (reporter), agents (assignee) and sla_policies.
 */
#[Exclude]
#[Table('tickets')]
#[Column('id', 'bigint', notnull: true, sequence: true)]
#[Column('ref', 'varchar', length: 36)]
#[Column('subject', 'varchar', length: 200, notnull: true)]
#[Column('body', 'text')]
#[Column('status', 'varchar', length: 20, notnull: true, default: 'new')]
#[Column('priority', 'varchar', length: 20, notnull: true, default: 'normal')]
#[Column('channel', 'varchar', length: 20, notnull: true, default: 'web')]
#[Column('customer_id', 'bigint', notnull: true)]
#[Column('agent_id', 'bigint')]
#[Column('sla_policy_id', 'bigint')]
#[Column('tags', 'text')]
#[Column('satisfaction', 'bigint')]
#[Column('due_at', 'bigint')]
#[Column('resolved_at', 'bigint')]
#[Column('escalated_at', 'bigint')]
#[Column('sla_breached_at', 'bigint')]
#[Column('created_at', 'bigint', notnull: true, default: 0)]
#[Column('user_id', 'bigint', notnull: true, default: 0)]
#[Column('assignee_user_id', 'bigint', notnull: true, default: 0)]
#[Index('idx_helpdesk_tickets_status', ['status'])]
#[Index('idx_helpdesk_tickets_agent', ['agent_id'])]
#[Index('idx_helpdesk_tickets_customer', ['customer_id'])]
#[Index('idx_helpdesk_tickets_user', ['user_id'])]
#[Index('idx_helpdesk_tickets_assignee_user', ['assignee_user_id'])]
final class TicketsTable {}
