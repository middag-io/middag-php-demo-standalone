<?php

declare(strict_types=1);

/**
 * middag-io/demo-standalone — standalone proof harness for the MIDDAG OSS stack.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Demo\Helpdesk\Notification;

use Middag\Demo\Helpdesk\Event\TicketCreated;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Listens for the TicketCreated domain event and mails the help desk the
 * ticket summary. Registered by #[AsEventListener]; the event type of
 * __invoke() names the event.
 */
#[AsEventListener]
final class MailOnTicketCreated
{
    /** @var list<int> */
    private array $notified = [];

    public function __construct(private readonly TicketCreatedNotifier $mail) {}

    public function __invoke(TicketCreated $event): void
    {
        $this->mail->notify($event->ticketId);
        $this->notified[] = $event->ticketId;
    }

    /**
     * The tickets this listener mailed about in this process.
     *
     * @return list<int>
     */
    public function notified(): array
    {
        return $this->notified;
    }
}
