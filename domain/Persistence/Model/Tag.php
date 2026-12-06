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

use Middag\Framework\Persistence\Attribute\EntityType;
use Symfony\Component\DependencyInjection\Attribute\Exclude;

/**
 * A ticket tag (Active Record), joined to tickets through helpdesk_ticket_tags.
 *
 * @property null|int $id
 * @property string   $name
 */
#[Exclude]
#[EntityType(key: 'tag', label: 'Tag')]
final class Tag extends HelpdeskModel
{
    protected string $table = 'helpdesk_tags';

    protected array $fillable = ['name'];

    /** @var list<string> */
    protected array $hidden = [];

    protected array $casts = ['id' => 'int'];
}
