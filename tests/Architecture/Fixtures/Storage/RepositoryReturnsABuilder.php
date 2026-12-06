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

namespace Middag\Demo\Helpdesk\Fixture;

use Middag\Framework\Persistence\ModelQuery;
use Middag\Demo\Helpdesk\Persistence\Model\Ticket;

final class RepositoryReturnsABuilder
{
    public static function open(): ModelQuery
    {
        return Ticket::query()->where('status', 'open');
    }
}
