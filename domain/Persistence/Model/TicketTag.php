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

use Symfony\Component\DependencyInjection\Attribute\Exclude;

/**
 * A row of the helpdesk_ticket_tags pivot (Ticket <-> Tag).
 *
 * @property null|int $id
 * @property int      $ticket_id
 * @property int      $tag_id
 */
#[Exclude]
final class TicketTag extends HelpdeskModel
{
    protected string $table = 'helpdesk_ticket_tags';

    protected array $fillable = ['ticket_id', 'tag_id'];

    /** @var list<string> */
    protected array $hidden = [];

    protected array $casts = ['id' => 'int', 'ticket_id' => 'int', 'tag_id' => 'int'];
}
