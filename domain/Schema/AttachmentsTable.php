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

use Middag\Demo\Helpdesk\Persistence\Repository\AttachmentRepository;
use Middag\Framework\Database\Attribute\Column;
use Middag\Framework\Database\Attribute\Index;
use Middag\Framework\Database\Attribute\Table;
use Symfony\Component\DependencyInjection\Attribute\Exclude;

/**
 * Schema descriptor for the Active-Record `helpdesk_attachments` table (help-desk demo).
 *
 * A file attached to a ticket. An upload is stored first as `pending` under a
 * random upload token; the ticket form sends the token back and the row turns
 * `attached`. Reached via {@see AttachmentRepository}.
 */
#[Exclude]
#[Table('helpdesk_attachments')]
#[Column('id', 'bigint', notnull: true, sequence: true)]
#[Column('ticket_id', 'bigint', notnull: true)]
#[Column('user_id', 'bigint', notnull: true, default: 0)]
#[Column('token', 'varchar', length: 32, notnull: true)]
#[Column('name', 'varchar', length: 190, notnull: true)]
#[Column('type', 'varchar', length: 100, notnull: true)]
#[Column('size', 'bigint', notnull: true, default: 0)]
#[Column('status', 'varchar', length: 16, notnull: true, default: 'pending')]
#[Column('created_at', 'bigint', notnull: true, default: 0)]
#[Index('idx_helpdesk_attachments_token', ['token'], unique: true)]
#[Index('idx_helpdesk_attachments_ticket', ['ticket_id'])]
final class AttachmentsTable {}
