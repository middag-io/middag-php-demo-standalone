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

namespace Middag\Demo\Helpdesk\Notification;

use Middag\Demo\Helpdesk\Entity\Ticket;
use Middag\Demo\Helpdesk\Persistence\Repository\TicketRepository;
use Middag\Framework\Filesystem\Contract\FilesystemInterface;
use Symfony\Component\DependencyInjection\Attribute\Lazy;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * Mails the help desk about a created ticket, with a text summary attached.
 * The summary is written to the attachment store first, so the attachment is
 * read back from the same FilesystemInterface the uploads use.
 *
 * It runs in the worker, from MailNewTicketCommandHandler, never inside the
 * request that creates the ticket: a mailer that throws fails the message,
 * which the transport retries and then keeps in the failure transport.
 *
 * `#[Lazy]`: the container hands out a lazy object, so the mailer transport
 * and the attachment store are built on the first notify(), not when the
 * handler that holds the notifier is created. Lazy objects cannot be final.
 */
#[Lazy]
readonly class TicketCreatedNotifier
{
    public const string HELPDESK = 'helpdesk@middag.io';

    /** The summary of a ticket in the filesystem; it quotes the subject, so a privacy delete removes it. */
    public const string SUMMARY_PATH = 'tickets/%d/summary.txt';

    public function __construct(
        private MailerInterface $mailer,
        private FilesystemInterface $files,
        private TicketRepository $tickets,
    ) {}

    public function notify(int $ticketId): void
    {
        $ticket = $this->tickets->find($ticketId);
        if (!$ticket instanceof Ticket) {
            return;
        }

        $path = sprintf(self::SUMMARY_PATH, $ticketId);
        $this->files->write($path, sprintf("#%d %s\nPriority: %s\nChannel: %s\n", $ticketId, $ticket->subject, $ticket->priority, $ticket->channel));

        $this->mailer->send((new Email())
            ->from(new Address('noreply@middag.io', 'Demo'))
            ->to(new Address(self::HELPDESK, 'Help desk'))
            ->subject(sprintf('New ticket #%d: %s', $ticketId, $ticket->subject))
            ->text(sprintf('A %s ticket was opened. The summary is attached.', $ticket->priority))
            ->attach($this->files->read($path), 'ticket-' . $ticketId . '.txt', 'text/plain'));
    }
}
