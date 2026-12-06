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

namespace Middag\Demo\Helpdesk\Shell\Standalone\Entity;

use Middag\Framework\Persistence\Contract\EntityInterface;

/**
 * A standalone login: the standalone app owns its users, so it stores the
 * password hash and the domain capability keys the session carries after login.
 */
final readonly class User implements EntityInterface
{
    /**
     * @param list<string> $capabilities domain capability keys (definitions of domain/Security)
     */
    public function __construct(
        private ?int $id,
        public string $email,
        public string $name,
        public string $passwordHash,
        public array $capabilities = [],
        public int $createdAt = 0,
    ) {}

    public function getId(): ?int
    {
        return $this->id;
    }

    public function withPasswordHash(string $hash): self
    {
        return new self($this->id, $this->email, $this->name, $hash, $this->capabilities, $this->createdAt);
    }

    /**
     * @param list<string> $capabilities
     */
    public function withCapabilities(array $capabilities): self
    {
        return new self($this->id, $this->email, $this->name, $this->passwordHash, $capabilities, $this->createdAt);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'email' => $this->email,
            'name' => $this->name,
            'password_hash' => $this->passwordHash,
            'capabilities' => implode(',', $this->capabilities),
            'created_at' => $this->createdAt,
        ];
    }

    /**
     * The hash never leaves the repository through serialization.
     *
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return ['id' => $this->id, 'email' => $this->email, 'name' => $this->name, 'capabilities' => $this->capabilities];
    }
}
