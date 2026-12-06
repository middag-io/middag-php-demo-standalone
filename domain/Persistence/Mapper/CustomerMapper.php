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

use Middag\Demo\Helpdesk\Entity\Customer;
use Middag\Framework\Persistence\Contract\EntityInterface;
use Middag\Framework\Persistence\Mapper\AbstractMapper;

/**
 * Row <-> {@see Customer} translator (Doctrine-style hydration).
 *
 * @extends AbstractMapper<Customer>
 */
final class CustomerMapper extends AbstractMapper
{
    /**
     * @param array<string, mixed> $record
     * @param array<string, mixed> $metadata
     */
    public function dbToDomain(array $record, array $metadata): Customer
    {
        return new Customer(
            id: isset($record['id']) ? (int) $record['id'] : null,
            name: (string) ($record['name'] ?? ''),
            email: (string) ($record['email'] ?? ''),
            phone: isset($record['phone']) ? (string) $record['phone'] : null,
            company: isset($record['company']) ? (string) $record['company'] : null,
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
