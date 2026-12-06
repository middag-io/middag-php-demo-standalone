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
 * Command: edit an existing ticket's mutable fields (not its status — that is a
 * {@see TransitionTicketCommand}, to keep the state machine explicit).
 */
final readonly class UpdateTicketCommand implements CommandInterface
{
    public function __construct(
        public int $id,
        public string $subject,
        public ?string $body = null,
        public string $priority = 'normal',
        public string $channel = 'web',
        public ?int $agentId = null,
        public ?int $slaPolicyId = null,
        public ?string $tags = null,
        public ?int $satisfaction = null,
    ) {}

    /** @return array<string, mixed> */
    public function toPayload(): array
    {
        return [
            'id' => $this->id,
            'subject' => $this->subject,
            'body' => $this->body,
            'priority' => $this->priority,
            'channel' => $this->channel,
            'agent_id' => $this->agentId,
            'sla_policy_id' => $this->slaPolicyId,
            'tags' => $this->tags,
            'satisfaction' => $this->satisfaction,
        ];
    }

    /** @param array<string, mixed> $payload */
    public static function fromPayload(array $payload): static
    {
        return new self(
            id: (int) ($payload['id'] ?? 0),
            subject: (string) ($payload['subject'] ?? ''),
            body: isset($payload['body']) ? (string) $payload['body'] : null,
            priority: (string) ($payload['priority'] ?? 'normal'),
            channel: (string) ($payload['channel'] ?? 'web'),
            agentId: isset($payload['agent_id']) && $payload['agent_id'] !== '' ? (int) $payload['agent_id'] : null,
            slaPolicyId: isset($payload['sla_policy_id']) && $payload['sla_policy_id'] !== '' ? (int) $payload['sla_policy_id'] : null,
            tags: isset($payload['tags']) ? (string) $payload['tags'] : null,
            satisfaction: isset($payload['satisfaction']) && $payload['satisfaction'] !== '' ? (int) $payload['satisfaction'] : null,
        );
    }
}
