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
 * A tag a ticket carries, stored once by name.
 */
final class Tag implements EntityInterface
{
    public function __construct(
        private readonly ?int $id,
        public string $name,
    ) {}

    public function getId(): ?int
    {
        return $this->id;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return ['id' => $this->id, 'name' => $this->name];
    }

    public function jsonSerialize(): mixed
    {
        return $this->toArray();
    }
}
