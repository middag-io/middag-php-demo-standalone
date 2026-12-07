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

namespace Middag\Demo\Helpdesk\Entity;

use Middag\Framework\Persistence\Contract\EntityInterface;

/**
 * A support ticket: the central aggregate of the help desk.
 *
 * Persistence-ignorant: TicketRepository reads and writes it through the
 * active-record model of `tickets`, and TicketMapper translates the
 * model attributes. The closed lists of status and priority are the ones the
 * model's saving guard enforces.
 *
 * The escalation marks are read-only: the mapper sets them from the stored
 * row, and only TicketRepository::claimMark() writes them.
 */
final class Ticket implements EntityInterface
{
    public const array STATUSES = ['new', 'open', 'pending', 'resolved', 'closed'];

    public const array PRIORITIES = ['low', 'normal', 'high', 'urgent'];

    /**
     * The fields toArray() carries for the mapper and jsonSerialize() leaves
     * out: the satisfaction score is the customer's private answer (agents
     * read it on the ticket page), the escalation marks are internal
     * bookkeeping of the SLA sweep, and the user ids are the host's personal
     * data, read only by its privacy request.
     */
    public const array HIDDEN = ['satisfaction', 'escalated_at', 'sla_breached_at', 'user_id', 'assignee_user_id'];

    public function __construct(
        private readonly ?int $id,
        public string $subject,
        public ?string $ref = null,
        public ?string $body = null,
        public string $status = 'new',
        public string $priority = 'normal',
        public string $channel = 'web',
        public int $customerId = 0,
        public ?int $agentId = null,
        public ?int $slaPolicyId = null,
        public ?string $tags = null,
        public ?int $satisfaction = null,
        public ?int $dueAt = null,
        public ?int $resolvedAt = null,
        public readonly ?int $escalatedAt = null,
        public readonly ?int $slaBreachedAt = null,
        public int $createdAt = 0,
        public int $userId = 0,
        public int $assigneeUserId = 0,
    ) {}

    public function getId(): ?int
    {
        return $this->id;
    }

    /** Whether the ticket is still open (not resolved, not closed). */
    public function isOpen(): bool
    {
        return !\in_array($this->status, ['resolved', 'closed'], true);
    }

    /** The value of an escalation mark column, or null while it is unset. */
    public function mark(string $column): ?int
    {
        return match ($column) {
            'escalated_at' => $this->escalatedAt,
            'sla_breached_at' => $this->slaBreachedAt,
            default => null,
        };
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'ref' => $this->ref,
            'subject' => $this->subject,
            'body' => $this->body,
            'status' => $this->status,
            'priority' => $this->priority,
            'channel' => $this->channel,
            'customer_id' => $this->customerId,
            'agent_id' => $this->agentId,
            'sla_policy_id' => $this->slaPolicyId,
            'tags' => $this->tags,
            'satisfaction' => $this->satisfaction,
            'due_at' => $this->dueAt,
            'resolved_at' => $this->resolvedAt,
            'escalated_at' => $this->escalatedAt,
            'sla_breached_at' => $this->slaBreachedAt,
            'created_at' => $this->createdAt,
            'user_id' => $this->userId,
            'assignee_user_id' => $this->assigneeUserId,
        ];
    }

    /** @return array<string, mixed> every field of {@see toArray()} except the HIDDEN ones */
    public function jsonSerialize(): array
    {
        return array_diff_key($this->toArray(), array_flip(self::HIDDEN));
    }
}
