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

use Middag\Demo\Helpdesk\Notification\TicketCreatedNotifier;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Handler for the async {@see MailNewTicketCommand}: runs when the worker
 * drains the `async` transport and hands the ticket to TicketCreatedNotifier,
 * which writes the summary and mails the help desk. A mailer that throws
 * fails this message only: Symfony's retry strategy runs it again, and after
 * the last retry it lands in the failure transport. A ticket deleted before
 * the worker runs is mailed about no more.
 */
#[AsMessageHandler]
final readonly class MailNewTicketCommandHandler
{
    public function __construct(private TicketCreatedNotifier $mail) {}

    public function __invoke(MailNewTicketCommand $command): void
    {
        $this->mail->notify($command->ticketId);
    }
}
