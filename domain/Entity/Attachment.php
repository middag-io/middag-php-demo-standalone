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
 * A file of a ticket: pending while its uploader has not attached it yet,
 * attached once the form is submitted with its upload token.
 */
final class Attachment implements EntityInterface
{
    public const string PENDING = 'pending';

    public const string ATTACHED = 'attached';

    /** Seconds a pending upload waits to be attached before it is purged. */
    public const int PENDING_TTL = 1800;

    /** Pending uploads one user may hold at a time. */
    public const int MAX_PENDING_PER_USER = 5;

    /** Attached files one ticket may hold. */
    public const int MAX_ATTACHED_PER_TICKET = 10;

    /** An upload token is 16 random bytes in hex. */
    public const string TOKEN_PATTERN = '/^[0-9a-f]{32}$/';

    /**
     * The fields toArray() carries for the mapper and jsonSerialize() leaves
     * out: the upload token is a bearer secret of the uploader, and the
     * uploader's id stays with it.
     */
    public const array HIDDEN = ['token', 'user_id'];

    public function __construct(
        private readonly ?int $id,
        public int $ticketId,
        public int $userId,
        public string $token,
        public string $name,
        public string $type,
        public int $size,
        public string $status = self::PENDING,
        public int $createdAt = 0,
    ) {}

    public function getId(): ?int
    {
        return $this->id;
    }

    /**
     * Whether this user may download the file: anyone signed in once it is
     * attached, only its uploader while it is pending (the form's preview).
     */
    public function isDownloadableBy(int $userId): bool
    {
        return $this->status === self::ATTACHED
            || ($this->status === self::PENDING && $this->userId === $userId);
    }

    /**
     * The file's path in the files area: the random token with the inert
     * `.bin` extension, never the client's name or extension (DEMO-002, rule
     * 6). A store that refuses a name without an extension, as the WordPress
     * protected store does, accepts it; the download keeps the original name.
     */
    public function path(): string
    {
        return 'attachments/' . $this->token . '.bin';
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'ticket_id' => $this->ticketId,
            'user_id' => $this->userId,
            'token' => $this->token,
            'name' => $this->name,
            'type' => $this->type,
            'size' => $this->size,
            'status' => $this->status,
            'created_at' => $this->createdAt,
        ];
    }

    /** @return array<string, mixed> every field of {@see toArray()} except the HIDDEN ones */
    public function jsonSerialize(): array
    {
        return array_diff_key($this->toArray(), array_flip(self::HIDDEN));
    }
}
