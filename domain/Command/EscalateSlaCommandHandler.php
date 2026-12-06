<?php

declare(strict_types=1);

/**
 * middag-io/demo-standalone — standalone proof harness for the MIDDAG OSS stack.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Demo\Helpdesk\Command;

use Middag\Demo\Helpdesk\Persistence\Model\Comment;
use Middag\Demo\Helpdesk\Persistence\Model\Ticket;
use Middag\Framework\Database\Contract\ConnectionAdapterInterface;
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
 * failed attempt leaves nothing behind, so a retry writes one comment. A ticket
 * already marked for the reason is skipped, so a duplicate message escalates
 * nothing. A ticket the saving guard refuses throws TicketNotSavedException,
 * which rolls the comment back and reaches Messenger as
 * UnrecoverableMessageHandlingException: the guard refuses a retry the same
 * way, so the message goes to the failure transport.
 */
#[AsMessageHandler]
final readonly class EscalateSlaCommandHandler
{
    public function __construct(
        private LoggerInterface $logger,
        private HookManagerInterface $hooks,
        private ConnectionAdapterInterface $connection,
    ) {}

    public function __invoke(EscalateSlaCommand $command): int
    {
        $ticket = Ticket::find($command->ticketId);

        // A retry cannot bring a deleted ticket back: the message goes straight
        // to the failure transport instead of through the retry strategy.
        if (!$ticket instanceof Ticket) {
            throw new UnrecoverableMessageHandlingException(sprintf('Ticket %d no longer exists; the SLA escalation cannot run.', $command->ticketId));
        }

        if (null !== $ticket->getAttribute($command->markColumn())) {
            $this->logger->info('SLA escalation skipped: already escalated', ['ticket' => $command->ticketId, 'reason' => $command->reason]);

            return 0;
        }

        try {
            return (int) $this->connection->transaction(fn (): int => $this->escalate($command));
        } catch (TicketNotSavedException $ticketNotSavedException) {
            // The saving guard refuses the same row the same way on a retry.
            throw new UnrecoverableMessageHandlingException($ticketNotSavedException->getMessage(), 0, $ticketNotSavedException);
        }
    }

    private function escalate(EscalateSlaCommand $command): int
    {
        // Read the mark again inside the transaction: a message handled by
        // another worker since the read above has set it. On SQLite the
        // second writer then waits for the first to commit; excluding a
        // concurrent worker on every database needs the affected row count of
        // a conditional update, which the framework provides in its next
        // release candidate (DEMO-001, "Tests that prove it").
        // The mark is written on this fresh read, never on the row read before
        // the transaction: save() writes every column, so writing the earlier
        // copy would undo a change made in between (a status set by an agent,
        // the mark of the other reason).
        $ticket = Ticket::find($command->ticketId);
        if (!$ticket instanceof Ticket) {
            throw new UnrecoverableMessageHandlingException(sprintf('Ticket %d no longer exists; the SLA escalation cannot run.', $command->ticketId));
        }

        if (null !== $ticket->getAttribute($command->markColumn())) {
            $this->logger->info('SLA escalation skipped: already escalated', ['ticket' => $command->ticketId, 'reason' => $command->reason]);

            return 0;
        }

        $comment = new Comment([
            'ticket_id' => $command->ticketId,
            'author' => 'SLA monitor',
            'body' => EscalateSlaCommand::REASON_BREACH === $command->reason
                ? sprintf(
                    'SLA breach: %s-priority ticket "%s" passed its due time and was escalated to a supervisor.',
                    $command->priority,
                    (string) $ticket->subject,
                )
                : sprintf(
                    'SLA escalation: %s-priority ticket "%s" auto-escalated to a supervisor for first response.',
                    $command->priority,
                    (string) $ticket->subject,
                ),
            'is_internal' => true,
            'created_at' => time(),
        ]);
        $comment->save();

        $ticket->setAttribute($command->markColumn(), time());
        // A refused write throws, so the transaction rolls the comment back.
        if (!$ticket->save()) {
            throw TicketNotSavedException::refused('escalation', $command->ticketId);
        }

        $commentId = (int) $comment->getKey();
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
