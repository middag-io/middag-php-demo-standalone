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

use Doctrine\DBAL\Connection;

final class MapperReferencesDoctrineDbal
{
    public function __construct(private readonly Connection $connection) {}

    public function wipe(): void
    {
        $this->connection->executeStatement('DELETE FROM helpdesk_tickets');
    }
}
