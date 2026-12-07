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

use Middag\Demo\Helpdesk\Persistence\Repository\CommentRepository;
use Middag\Framework\Database\Attribute\Column;
use Middag\Framework\Database\Attribute\Index;
use Middag\Framework\Database\Attribute\Table;
use Symfony\Component\DependencyInjection\Attribute\Exclude;

/**
 * Schema descriptor for the Active-Record `comments` table (help-desk demo).
 *
 * A comment on a ticket — the append-heavy feed rendered as activity_timeline.
 * Reached via {@see CommentRepository}.
 */
#[Exclude]
#[Table('comments')]
#[Column('id', 'bigint', notnull: true, sequence: true)]
#[Column('ticket_id', 'bigint', notnull: true)]
#[Column('author', 'varchar', length: 120, notnull: true)]
#[Column('body', 'text')]
#[Column('is_internal', 'boolean', notnull: true, default: 0)]
#[Column('created_at', 'bigint', notnull: true, default: 0)]
#[Column('user_id', 'bigint', notnull: true, default: 0)]
#[Column('deleted_at', 'bigint')]
#[Index('idx_helpdesk_comments_ticket', ['ticket_id'])]
#[Index('idx_helpdesk_comments_user', ['user_id'])]
final class CommentsTable {}
