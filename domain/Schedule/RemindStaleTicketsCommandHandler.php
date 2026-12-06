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

namespace Middag\Demo\Helpdesk\Schedule;

use Middag\Demo\Helpdesk\Persistence\Model\Ticket;
use Middag\Framework\Kernel\Contract\HookManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Finds the tickets waiting in `pending` for longer than STALE_AFTER, fires
 * `demo.ticket.stale` once per ticket for any listener, logs the reminder and
 * returns the ticket ids it reminded about.
 */
#[AsMessageHandler]
final readonly class RemindStaleTicketsCommandHandler
{
    /** Seconds a ticket may wait in `pending` before it is stale. */
    public const int STALE_AFTER = 3 * 86400;

    public function __construct(
        private HookManagerInterface $hooks,
        private LoggerInterface $logger,
    ) {}

    /**
     * @return list<int>
     */
    public function __invoke(RemindStaleTicketsCommand $command): array
    {
        $stale = Ticket::query()
            ->where('status', 'pending')
            ->where('created_at', '<', time() - self::STALE_AFTER)
            ->orderBy('id')
            ->get();

        /** @var list<int> $ids */
        $ids = $stale->map(static fn (Ticket $ticket): int => (int) $ticket->id)->values()->all();

        foreach ($ids as $id) {
            $this->hooks->doAction('demo.ticket.stale', $id);
        }

        $this->logger->info('Stale ticket reminder ran', ['stale' => $ids]);

        return $ids;
    }
}
