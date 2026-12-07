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

namespace Middag\Demo\Helpdesk\Persistence\Mapper;

use Middag\Demo\Helpdesk\Entity\Ticket;
use Middag\Framework\Persistence\Contract\EntityInterface;
use Middag\Framework\Persistence\Mapper\AbstractMapper;

/**
 * Model attributes (or a row) <-> {@see Ticket} translator.
 *
 * @extends AbstractMapper<Ticket>
 */
final class TicketMapper extends AbstractMapper
{
    /**
     * @param array<string, mixed> $record
     * @param array<string, mixed> $metadata
     */
    public function dbToDomain(array $record, array $metadata): Ticket
    {
        return new Ticket(
            id: isset($record['id']) ? (int) $record['id'] : null,
            subject: (string) ($record['subject'] ?? ''),
            ref: isset($record['ref']) ? (string) $record['ref'] : null,
            body: isset($record['body']) ? (string) $record['body'] : null,
            status: (string) ($record['status'] ?? 'new'),
            priority: (string) ($record['priority'] ?? 'normal'),
            channel: (string) ($record['channel'] ?? 'web'),
            customerId: (int) ($record['customer_id'] ?? 0),
            agentId: $this->intOrNull($record['agent_id'] ?? null),
            slaPolicyId: $this->intOrNull($record['sla_policy_id'] ?? null),
            tags: isset($record['tags']) ? (string) $record['tags'] : null,
            satisfaction: $this->intOrNull($record['satisfaction'] ?? null),
            dueAt: $this->intOrNull($record['due_at'] ?? null),
            resolvedAt: $this->intOrNull($record['resolved_at'] ?? null),
            escalatedAt: $this->intOrNull($record['escalated_at'] ?? null),
            slaBreachedAt: $this->intOrNull($record['sla_breached_at'] ?? null),
            createdAt: (int) ($record['created_at'] ?? 0),
            userId: (int) ($record['user_id'] ?? 0),
            assigneeUserId: (int) ($record['assignee_user_id'] ?? 0),
        );
    }

    /** @return array<string, mixed> */
    public function domainToDb(EntityInterface $entity): array
    {
        $data = $entity->toArray();

        if (($data['id'] ?? null) === null) {
            unset($data['id']);
        }

        return $data;
    }

    private function intOrNull(mixed $value): ?int
    {
        return $value === null || $value === '' ? null : (int) $value;
    }
}
