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

namespace Middag\Demo\Helpdesk\Persistence\Mapper;

use Middag\Demo\Helpdesk\Entity\SlaPolicy;
use Middag\Framework\Persistence\Contract\EntityInterface;
use Middag\Framework\Persistence\Mapper\AbstractMapper;

/**
 * Row <-> {@see SlaPolicy} translator (Doctrine-style hydration).
 *
 * @extends AbstractMapper<SlaPolicy>
 */
final class SlaPolicyMapper extends AbstractMapper
{
    /**
     * @param array<string, mixed> $record
     * @param array<string, mixed> $metadata
     */
    public function dbToDomain(array $record, array $metadata): SlaPolicy
    {
        return new SlaPolicy(
            id: isset($record['id']) ? (int) $record['id'] : null,
            name: (string) ($record['name'] ?? ''),
            priority: (string) ($record['priority'] ?? 'normal'),
            responseMinutes: (int) ($record['response_minutes'] ?? 60),
            resolutionMinutes: (int) ($record['resolution_minutes'] ?? 1440),
            createdAt: (int) ($record['created_at'] ?? 0),
        );
    }

    /** @return array<string, mixed> */
    public function domainToDb(EntityInterface $entity): array
    {
        $data = $entity->toArray();

        if (($data['id'] ?? null) === null) {
            unset($data['id']);
        }

        return $data;
    }
}
