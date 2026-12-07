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
 * Command: append a comment to a ticket's activity feed.
 */
final readonly class AddCommentCommand implements CommandInterface
{
    public function __construct(
        public int $ticketId,
        public string $author,
        public string $body,
        public bool $isInternal = false,
        public int $userId = 0,
    ) {}

    /** @return array<string, mixed> */
    public function toPayload(): array
    {
        return [
            'ticket_id' => $this->ticketId,
            'author' => $this->author,
            'body' => $this->body,
            'is_internal' => $this->isInternal,
            'user_id' => $this->userId,
        ];
    }

    /** @param array<string, mixed> $payload */
    public static function fromPayload(array $payload): static
    {
        return new self(
            ticketId: (int) ($payload['ticket_id'] ?? 0),
            author: (string) ($payload['author'] ?? ''),
            body: (string) ($payload['body'] ?? ''),
            isInternal: (bool) ($payload['is_internal'] ?? false),
            userId: (int) ($payload['user_id'] ?? 0),
        );
    }
}
