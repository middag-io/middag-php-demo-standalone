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
 * A comment of a ticket's feed. An internal comment is shown to agents only.
 */
final class Comment implements EntityInterface
{
    /** The fields toArray() carries for the mapper and jsonSerialize() leaves out: the author's user id. */
    public const array HIDDEN = ['user_id'];

    public function __construct(
        private readonly ?int $id,
        public int $ticketId,
        public string $author,
        public string $body,
        public bool $isInternal = false,
        public int $createdAt = 0,
        public int $userId = 0,
        public ?int $deletedAt = null,
    ) {}

    /** Whether the author's privacy request anonymised the comment. */
    public function isDeleted(): bool
    {
        return $this->deletedAt !== null;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'ticket_id' => $this->ticketId,
            'author' => $this->author,
            'body' => $this->body,
            'is_internal' => $this->isInternal,
            'created_at' => $this->createdAt,
            'user_id' => $this->userId,
            'deleted_at' => $this->deletedAt,
        ];
    }

    /** @return array<string, mixed> every field of {@see toArray()} except the HIDDEN ones */
    public function jsonSerialize(): array
    {
        return array_diff_key($this->toArray(), array_flip(self::HIDDEN));
    }
}
