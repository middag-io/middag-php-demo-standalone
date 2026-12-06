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

use InvalidArgumentException;
use Middag\Framework\Persistence\Attribute\EntityType;
use Middag\Framework\Persistence\Relation\BelongsToMany;
use Middag\Framework\Persistence\Relation\HasMany;
use Middag\Framework\Persistence\Relation\HasOne;
use Symfony\Component\DependencyInjection\Attribute\Exclude;

/**
 * Active-Record ticket — the Laravel-Eloquent-style experience.
 *
 * The write-heavy heart of the help-desk demo: a ticket with a status state
 * machine (new|open|pending|resolved|closed), an assignee (agent_id) and a
 * reporter (customer_id). Mirrors the data-mapper reference entities
 * (Agent/Customer/SlaPolicy) to prove paradigm parity on one SQLite engine.
 *
 * @property null|int    $id
 * @property null|string $ref
 * @property string      $subject
 * @property null|string $body
 * @property string      $status          new|open|pending|resolved|closed
 * @property string      $priority        low|normal|high|urgent
 * @property string      $channel         email|web|phone
 * @property int         $customer_id     helpdesk_customers.id (reporter)
 * @property null|int    $agent_id        helpdesk_agents.id (assignee)
 * @property null|int    $sla_policy_id   helpdesk_sla_policies.id
 * @property null|string $tags            comma-separated labels
 * @property null|int    $satisfaction    1..5 CSAT, set on close
 * @property null|int    $due_at          unix timestamp (SLA due)
 * @property null|int    $resolved_at     unix timestamp
 * @property null|int    $escalated_at    unix timestamp of the escalation on creation
 * @property null|int    $sla_breached_at unix timestamp of the escalation for a breached SLA
 * @property int         $created_at      unix timestamp
 */
#[Exclude]
#[EntityType(key: 'ticket', label: 'Ticket')]
final class Ticket extends HelpdeskModel
{
    public const array STATUSES = ['new', 'open', 'pending', 'resolved', 'closed'];

    public const array PRIORITIES = ['low', 'normal', 'high', 'urgent'];

    /** The columns an escalation marks, one per reason. */
    public const array MARK_COLUMNS = ['escalated_at', 'sla_breached_at'];

    protected string $table = 'helpdesk_tickets';

    /** @var list<string> */
    protected array $fillable = [
        'ref', 'subject', 'body', 'status', 'priority', 'channel', 'customer_id',
        'agent_id', 'sla_policy_id', 'tags', 'satisfaction', 'due_at',
        'resolved_at', 'created_at',
    ];

    /**
     * The satisfaction score is the customer's private answer: it stays out
     * of toArray() and jsonSerialize() (agents read it on the ticket page).
     * The SLA escalation marks are internal bookkeeping of the sweep.
     *
     * @var list<string>
     */
    protected array $hidden = ['satisfaction', 'escalated_at', 'sla_breached_at'];

    /** @var array<string, string> */
    protected array $casts = [
        'id' => 'int',
        'customer_id' => 'int',
        'agent_id' => 'int',
        'sla_policy_id' => 'int',
        'satisfaction' => 'int',
        'due_at' => 'int',
        'resolved_at' => 'int',
        'escalated_at' => 'int',
        'sla_breached_at' => 'int',
        'created_at' => 'int',
    ];

    /**
     * The comment feed of the ticket.
     */
    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class, 'ticket_id');
    }

    /**
     * The comment that opened the ticket (the seed and the create flow write it first).
     */
    public function openingComment(): HasOne
    {
        return $this->hasOne(Comment::class, 'ticket_id');
    }

    /**
     * The tags of the ticket, through the helpdesk_ticket_tags pivot.
     */
    public function tagModels(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'helpdesk_ticket_tags', 'ticket_id', 'tag_id');
    }

    /**
     * Register the cancelable `saving` guard: a ticket whose status or
     * priority is outside the closed lists is never written (save() returns
     * false). The model slot binder calls it once the event dispatcher is set.
     */
    public static function guardLifecycle(): void
    {
        self::flushEventListeners();
        // A new ticket without a status takes the column default (`new`).
        self::saving(static fn (self $ticket): bool => \in_array($ticket->getAttribute('status') ?? 'new', self::STATUSES, true)
            && \in_array($ticket->getAttribute('priority'), self::PRIORITIES, true));
    }

    /**
     * Set $column to $now on the ticket only while it is still unset, and
     * return the number of rows changed: 1 for the caller that claimed the
     * mark, 0 when another one did first or the ticket is gone. The update
     * goes through the query builder, so the table name gets the host's
     * prefix from the dialect; $column must be one of MARK_COLUMNS.
     */
    public static function claimMark(int $id, string $column, int $now): int
    {
        if (!\in_array($column, self::MARK_COLUMNS, true)) {
            throw new InvalidArgumentException(sprintf('Unknown escalation mark column "%s".', $column));
        }

        return self::query()->where('id', $id)->whereNull($column)->update([$column => $now]);
    }
}
