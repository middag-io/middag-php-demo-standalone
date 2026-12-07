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

use Middag\Demo\Helpdesk\Entity\Comment;
use Middag\Demo\Helpdesk\Entity\Ticket;
use Middag\Demo\Helpdesk\Persistence\Repository\CommentRepository;
use Middag\Demo\Helpdesk\Persistence\Repository\TicketRepository;
use Middag\Framework\Kernel\Contract\HookManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;

/**
 * Handler for the async {@see EscalateSlaCommand}. Runs only when the Messenger worker
 * drains the transport (proving the enqueue→route→transport→drain→handler async
 * round-trip), so the escalation happens off the create request's critical path.
 *
 * Side effects (the OSS "notify" = logged + an internal comment, never real SMTP):
 *  - appends an internal (agent-only) escalation comment to the ticket feed
 *  - logs the notification
 *  - fires `demo.ticket.escalated` for any further host listeners
 *
 * A ticket deleted before the worker runs throws
 * UnrecoverableMessageHandlingException: the message skips the retries and
 * lands in the failure transport (`messenger:failed:show` lists it). Any other
 * exception goes through Symfony's retry strategy of the transport.
 *
 * The comment, the mark of the reason (`escalated_at` on creation,
 * `sla_breached_at` for a breached SLA) and the hook run in one transaction: a
 * failed attempt leaves nothing behind, so a retry writes one comment. The mark
 * is claimed by a conditional update (`... WHERE <mark> IS NULL`): a duplicate
 * message, or a second worker handling the same escalation at the same time,
 * changes no row and leaves without writing. A ticket the saving guard refuses
 * throws TicketNotSavedException, which rolls the claim back and reaches
 * Messenger as
 * UnrecoverableMessageHandlingException: the guard refuses a retry the same
 * way, so the message goes to the failure transport.
 */
#[AsMessageHandler]
final readonly class EscalateSlaCommandHandler
{
    public function __construct(
        private LoggerInterface $logger,
        private HookManagerInterface $hooks,
        private TicketRepository $tickets,
        private CommentRepository $comments,
    ) {}

    public function __invoke(EscalateSlaCommand $command): int
    {
        $ticket = $this->tickets->find($command->ticketId);

        // A retry cannot bring a deleted ticket back: the message goes straight
        // to the failure transport instead of through the retry strategy.
        if (!$ticket instanceof Ticket) {
            throw new UnrecoverableMessageHandlingException(sprintf('Ticket %d no longer exists; the SLA escalation cannot run.', $command->ticketId));
        }

        if (null !== $ticket->mark($command->markColumn())) {
            $this->logger->info('SLA escalation skipped: already escalated', ['ticket' => $command->ticketId, 'reason' => $command->reason]);

            return 0;
        }

        try {
            return $this->tickets->transaction(fn (): int => $this->escalate($command));
        } catch (TicketNotSavedException $ticketNotSavedException) {
            // The saving guard refuses the same row the same way on a retry.
            throw new UnrecoverableMessageHandlingException($ticketNotSavedException->getMessage(), 0, $ticketNotSavedException);
        }
    }

    private function escalate(EscalateSlaCommand $command): int
    {
        $column = $command->markColumn();
        if (!\in_array($column, TicketRepository::MARK_COLUMNS, true)) {
            throw new UnrecoverableMessageHandlingException(sprintf('Unknown escalation mark column "%s".', $column));
        }

        // Claim the mark with a conditional update: of two workers handling
        // the same escalation at the same time, only the one whose update
        // changes the row goes on; the other leaves without writing.
        $now = time();
        $claimed = $this->tickets->claimMark($command->ticketId, $column, $now);
        if (1 !== $claimed) {
            if (!$this->tickets->find($command->ticketId) instanceof Ticket) {
                throw new UnrecoverableMessageHandlingException(sprintf('Ticket %d no longer exists; the SLA escalation cannot run.', $command->ticketId));
            }

            $this->logger->info('SLA escalation skipped: already escalated', ['ticket' => $command->ticketId, 'reason' => $command->reason]);

            return 0;
        }

        // Read the row after the claim, which holds its write lock, and save
        // it through the repository, which saves through the model, so the
        // saving guard still validates it. The copy read before the
        // transaction is never written: it would undo a change made in
        // between (a status set by an agent).
        $ticket = $this->tickets->find($command->ticketId);
        if (!$ticket instanceof Ticket) {
            throw new UnrecoverableMessageHandlingException(sprintf('Ticket %d no longer exists; the SLA escalation cannot run.', $command->ticketId));
        }

        // A refused write throws, so the transaction rolls the claim back.
        if (null === $this->tickets->store($ticket)) {
            throw TicketNotSavedException::refused('escalation', $command->ticketId);
        }

        $commentId = $this->comments->store(new Comment(
            id: null,
            ticketId: $command->ticketId,
            author: 'SLA monitor',
            body: EscalateSlaCommand::REASON_BREACH === $command->reason
                ? sprintf(
                    'SLA breach: %s-priority ticket #%d passed its due time and was escalated to a supervisor.',
                    $command->priority,
                    $command->ticketId,
                )
                : sprintf(
                    'SLA escalation: %s-priority ticket #%d auto-escalated to a supervisor for first response.',
                    $command->priority,
                    $command->ticketId,
                ),
            isInternal: true,
            createdAt: $now,
        ));
        // A refused comment throws, so the transaction rolls the claim back.
        if (null === $commentId) {
            throw TicketNotSavedException::refused('escalation comment', $command->ticketId);
        }

        $this->logger->info('SLA escalation notified', [
            'ticket' => $command->ticketId,
            'priority' => $command->priority,
            'reason' => $command->reason,
            'comment' => $commentId,
        ]);
        $this->hooks->doAction('demo.ticket.escalated', $command->ticketId, $command->priority);

        return $commentId;
    }
}
