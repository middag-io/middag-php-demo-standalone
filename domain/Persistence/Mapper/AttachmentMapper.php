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

use Middag\Demo\Helpdesk\Entity\Attachment;
use Middag\Framework\Persistence\Contract\EntityInterface;
use Middag\Framework\Persistence\Mapper\AbstractMapper;

/**
 * Model attributes (or a row) <-> {@see Attachment} translator.
 *
 * @extends AbstractMapper<Attachment>
 */
final class AttachmentMapper extends AbstractMapper
{
    /**
     * @param array<string, mixed> $record
     * @param array<string, mixed> $metadata
     */
    public function dbToDomain(array $record, array $metadata): Attachment
    {
        return new Attachment(
            id: isset($record['id']) ? (int) $record['id'] : null,
            ticketId: (int) ($record['ticket_id'] ?? 0),
            userId: (int) ($record['user_id'] ?? 0),
            token: (string) ($record['token'] ?? ''),
            name: (string) ($record['name'] ?? ''),
            type: (string) ($record['type'] ?? ''),
            size: (int) ($record['size'] ?? 0),
            status: (string) ($record['status'] ?? Attachment::PENDING),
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
