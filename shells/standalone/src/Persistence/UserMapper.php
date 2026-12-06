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

namespace Middag\Demo\Helpdesk\Shell\Standalone\Persistence;

use Middag\Demo\Helpdesk\Shell\Standalone\Entity\User;
use Middag\Framework\Persistence\Contract\EntityInterface;
use Middag\Framework\Persistence\Mapper\AbstractMapper;

/**
 * Row of `standalone_users` to User and back.
 *
 * @extends AbstractMapper<User>
 */
final class UserMapper extends AbstractMapper
{
    public function dbToDomain(array $record, array $metadata): User
    {
        return new User(
            id: isset($record['id']) ? (int) $record['id'] : null,
            email: (string) ($record['email'] ?? ''),
            name: (string) ($record['name'] ?? ''),
            passwordHash: (string) ($record['password_hash'] ?? ''),
            capabilities: array_values(array_filter(array_map(trim(...), explode(',', (string) ($record['capabilities'] ?? ''))), static fn (string $key): bool => $key !== '')),
            createdAt: (int) ($record['created_at'] ?? 0),
        );
    }

    public function domainToDb(EntityInterface $entity): array
    {
        $data = $entity->toArray();

        if (($data['id'] ?? null) === null) {
            unset($data['id']);
        }

        return $data;
    }
}
