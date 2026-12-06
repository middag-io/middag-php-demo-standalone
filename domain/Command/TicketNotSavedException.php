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

namespace Middag\Demo\Helpdesk\Command;

use DomainException;
use Middag\Demo\Helpdesk\Persistence\Model\Ticket;

/**
 * The cancelable `saving` guard of {@see Ticket} refused the write (a status
 * or priority outside the allowed values). A command handler throws it before
 * any tag, hook or event runs, so a refused ticket has no side effect.
 */
final class TicketNotSavedException extends DomainException
{
    public static function refused(string $operation, ?int $id = null): self
    {
        return new self(null === $id
            ? sprintf('The ticket was not saved: the saving guard refused the %s.', $operation)
            : sprintf('Ticket %d was not saved: the saving guard refused the %s.', $id, $operation));
    }
}
