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

namespace Middag\Demo\Helpdesk\Persistence\Model;

use Middag\Framework\Persistence\Attribute\EntityType;
use Middag\Framework\Persistence\Relation\BelongsTo;
use Symfony\Component\DependencyInjection\Attribute\Exclude;

/**
 * Active-Record comment — a single entry in a ticket's activity feed.
 *
 * Append-heavy child of {@see Ticket}; rendered as the activity_timeline block
 * on the ticket detail page. `is_internal` separates agent-only notes from
 * customer-visible replies.
 *
 * @property null|int $id
 * @property int      $ticket_id   tickets.id
 * @property string   $author      display name of the author
 * @property string   $body
 * @property bool     $is_internal agent-only note when true
 * @property int      $created_at  unix timestamp
 */
#[Exclude]
#[EntityType(key: 'comment', label: 'Comment')]
final class Comment extends HelpdeskModel
{
    protected string $table = 'comments';

    /** @var list<string> */
    protected array $fillable = ['ticket_id', 'author', 'body', 'is_internal', 'created_at', 'user_id', 'deleted_at'];

    /**
     * The agent-only flag decides who sees a comment; the author's user id
     * is read only by the host's privacy request.
     *
     * @var list<string>
     */
    protected array $hidden = ['user_id'];

    /** @var array<string, string> */
    protected array $casts = [
        'id' => 'int',
        'ticket_id' => 'int',
        'is_internal' => 'bool',
        'author' => TrimmedStringCast::class,
        'created_at' => 'int',
        'user_id' => 'int',
        'deleted_at' => 'int',
    ];

    /**
     * The ticket the comment belongs to.
     */
    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class, 'ticket_id');
    }
}
