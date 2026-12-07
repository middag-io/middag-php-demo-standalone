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

use Middag\Demo\Helpdesk\Entity\Comment;
use Middag\Framework\Persistence\Contract\EntityInterface;
use Middag\Framework\Persistence\Mapper\AbstractMapper;

/**
 * Model attributes (or a row) <-> {@see Comment} translator.
 *
 * @extends AbstractMapper<Comment>
 */
final class CommentMapper extends AbstractMapper
{
    /**
     * @param array<string, mixed> $record
     * @param array<string, mixed> $metadata
     */
    public function dbToDomain(array $record, array $metadata): Comment
    {
        return new Comment(
            id: isset($record['id']) ? (int) $record['id'] : null,
            ticketId: (int) ($record['ticket_id'] ?? 0),
            author: (string) ($record['author'] ?? ''),
            body: (string) ($record['body'] ?? ''),
            isInternal: (bool) ($record['is_internal'] ?? false),
            createdAt: (int) ($record['created_at'] ?? 0),
            userId: (int) ($record['user_id'] ?? 0),
            deletedAt: isset($record['deleted_at']) ? (int) $record['deleted_at'] : null,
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
