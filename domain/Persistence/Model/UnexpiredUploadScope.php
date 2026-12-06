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

namespace Middag\Demo\Helpdesk\Persistence\Model;

use Middag\Demo\Helpdesk\Entity\Attachment as AttachmentEntity;
use Middag\Framework\Persistence\Model;
use Middag\Framework\Persistence\ModelQuery;
use Middag\Framework\Persistence\Query\QueryBuilder;
use Middag\Framework\Persistence\Scope\Scope;
use Middag\Framework\Shared\Enum\Operator;
use Symfony\Component\DependencyInjection\Attribute\Exclude;

/**
 * The global scope of Attachment: a pending upload older than its TTL is
 * gone for every query, attached or not yet purged. Only the purge reads
 * past it, with withoutGlobalScope().
 */
#[Exclude]
final class UnexpiredUploadScope implements Scope
{
    public function apply(ModelQuery $query, Model $model): void
    {
        $cutoff = time() - AttachmentEntity::PENDING_TTL;

        $query->where(static fn (QueryBuilder $q): QueryBuilder => $q
            ->where('status', AttachmentEntity::ATTACHED)
            ->orWhere('created_at', Operator::Gte, $cutoff));
    }
}
