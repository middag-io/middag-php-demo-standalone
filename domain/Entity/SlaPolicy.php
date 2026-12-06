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
 * Data-Mapper SLA policy entity — read-mostly config joined into dashboards.
 *
 * Reached the data-mapper way ({@see SlaPolicyMapper} + {@see SlaPolicyRepository}).
 */
final class SlaPolicy implements EntityInterface
{
    public function __construct(
        private readonly ?int $id,
        public string $name,
        public string $priority = 'normal',
        public int $responseMinutes = 60,
        public int $resolutionMinutes = 1440,
        public int $createdAt = 0,
    ) {}

    public function getId(): ?int
    {
        return $this->id;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'priority' => $this->priority,
            'response_minutes' => $this->responseMinutes,
            'resolution_minutes' => $this->resolutionMinutes,
            'created_at' => $this->createdAt,
        ];
    }

    public function jsonSerialize(): mixed
    {
        return $this->toArray();
    }
}
