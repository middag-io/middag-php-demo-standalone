<?php

declare(strict_types=1);

/**
 * middag-io/demo-standalone — standalone proof harness for the MIDDAG OSS stack.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Demo\Helpdesk\Hook;

use Middag\Demo\Helpdesk\Command\EscalateSlaCommand;
use Middag\Demo\Helpdesk\Notification\TicketCreatedNotifier;
use Middag\Demo\Helpdesk\Notification\TicketWebhookNotifier;
use Middag\Framework\Kernel\Contract\HookManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * The help-desk string hooks on the injected HookManager:
 *
 * - `demo.ticket.subject` filters (applied by CreateTicketCommandHandler):
 *   priority 5 strips a "[draft] " marker, priority 10 collapses whitespace;
 * - `demo.ui.page` filter (applied by UiController::page());
 * - `demo.ticket.created` actions: the asynchronous SLA escalation of a high or
 *   urgent ticket (priority 10), the signed webhook (20) and the mail with the
 *   summary attached (30).
 *
 * HelpdeskModule::boot() reads it by id (tagged `middag.host_entry`) and calls
 * register() once per boot.
 */
#[AutoconfigureTag('middag.host_entry')]
final readonly class TicketHooks
{
    private const array ESCALATE_PRIORITIES = ['high', 'urgent'];

    public function __construct(
        private HookManagerInterface $hooks,
        private MessageBusInterface $bus,
        private LoggerInterface $logger,
        private TicketCreatedNotifier $mail,
        private TicketWebhookNotifier $webhook,
    ) {}

    public function register(): void
    {
        $this->hooks->addFilter(
            'demo.ticket.subject',
            static fn (string $subject): string => (string) preg_replace('/^\s*\[draft\]\s*/i', '', $subject),
            5,
            1,
        );
        $this->hooks->addFilter(
            'demo.ticket.subject',
            static fn (string $subject): string => (string) preg_replace('/\s+/', ' ', trim($subject)),
            10,
            1,
        );

        // Page-props filter: it writes only keys the page contract schema
        // defines, so the result stays valid.
        $this->hooks->addFilter(
            'demo.ui.page',
            static function (array $page): array {
                $page['page'] ??= [];
                $page['page']['subtitle'] = 'Filtered by the demo.ui.page hook';

                return $page;
            },
            10,
            1,
        );

        $bus = $this->bus;
        $logger = $this->logger;
        $this->hooks->addAction(
            'demo.ticket.created',
            static function (int $id, string $priority) use ($bus, $logger): void {
                if (!\in_array($priority, self::ESCALATE_PRIORITIES, true)) {
                    return;
                }

                $bus->dispatch(new EscalateSlaCommand($id, $priority));
                $logger->info('SLA escalation enqueued', ['ticket' => $id, 'priority' => $priority]);
            },
            10,
            2,
        );

        $webhook = $this->webhook;
        $this->hooks->addAction(
            'demo.ticket.created',
            static function (int $id, string $priority) use ($webhook): void {
                if ($webhook->enabled()) {
                    $webhook->notify('ticket.created', ['id' => $id, 'priority' => $priority]);
                }
            },
            20,
            2,
        );

        $mail = $this->mail;
        $this->hooks->addAction('demo.ticket.created', static function (int $id) use ($mail): void {
            $mail->notify($id);
        }, 30, 1);
    }
}
