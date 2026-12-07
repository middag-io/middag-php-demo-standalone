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
 * Data-Mapper agent entity — the Symfony-Doctrine-style experience.
 *
 * Persistence-ignorant reference data: {@see AgentMapper} translates rows and
 * {@see AgentRepository} persists it. Reached the data-mapper way, alongside the
 * model-backed {@see Ticket} — the demo's
 * dual-ORM parity story. `role` drives capability gating.
 */
final class Agent implements EntityInterface
{
    public const array ROLES = ['agent', 'supervisor', 'admin'];

    /** The fields toArray() carries for the mapper and jsonSerialize() leaves out: the agent's site user id. */
    public const array HIDDEN = ['user_id'];

    public function __construct(
        private readonly ?int $id,
        public string $name,
        public string $email,
        public string $role = 'agent',
        public bool $active = true,
        public int $createdAt = 0,
        public int $userId = 0,
    ) {}

    public function getId(): ?int
    {
        return $this->id;
    }

    public function isSupervisor(): bool
    {
        return $this->role === 'supervisor' || $this->role === 'admin';
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->role,
            'active' => $this->active,
            'created_at' => $this->createdAt,
            'user_id' => $this->userId,
        ];
    }

    /** @return array<string, mixed> every field of {@see toArray()} except the HIDDEN ones */
    public function jsonSerialize(): array
    {
        return array_diff_key($this->toArray(), array_flip(self::HIDDEN));
    }
}
