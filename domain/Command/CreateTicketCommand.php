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

namespace Middag\Demo\Helpdesk\Command;

use Middag\Framework\Bus\Contract\CommandInterface;

/**
 * Command: open a new ticket. Dispatched synchronously through the MessageBus,
 * resolved by the {Command}Handler convention. Primitive payload round-trips
 * through CommandSerializer (camelCase props, snake_case payload keys).
 */
final readonly class CreateTicketCommand implements CommandInterface
{
    public function __construct(
        public string $subject,
        public ?string $body = null,
        public string $priority = 'normal',
        public string $channel = 'web',
        public int $customerId = 0,
        public ?int $agentId = null,
        public ?int $slaPolicyId = null,
        public ?string $tags = null,
        public ?int $dueAt = null,
        public int $userId = 0,
    ) {}

    /** @return array<string, mixed> */
    public function toPayload(): array
    {
        return [
            'subject' => $this->subject,
            'body' => $this->body,
            'priority' => $this->priority,
            'channel' => $this->channel,
            'customer_id' => $this->customerId,
            'agent_id' => $this->agentId,
            'sla_policy_id' => $this->slaPolicyId,
            'tags' => $this->tags,
            'due_at' => $this->dueAt,
            'user_id' => $this->userId,
        ];
    }

    /** @param array<string, mixed> $payload */
    public static function fromPayload(array $payload): static
    {
        return new self(
            subject: (string) ($payload['subject'] ?? ''),
            body: isset($payload['body']) ? (string) $payload['body'] : null,
            priority: (string) ($payload['priority'] ?? 'normal'),
            channel: (string) ($payload['channel'] ?? 'web'),
            customerId: (int) ($payload['customer_id'] ?? 0),
            agentId: isset($payload['agent_id']) && $payload['agent_id'] !== '' ? (int) $payload['agent_id'] : null,
            slaPolicyId: isset($payload['sla_policy_id']) && $payload['sla_policy_id'] !== '' ? (int) $payload['sla_policy_id'] : null,
            tags: isset($payload['tags']) ? (string) $payload['tags'] : null,
            dueAt: isset($payload['due_at']) && $payload['due_at'] !== '' ? (int) $payload['due_at'] : null,
            userId: (int) ($payload['user_id'] ?? 0),
        );
    }
}
