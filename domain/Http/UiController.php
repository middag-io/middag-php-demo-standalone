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

namespace Middag\Demo\Helpdesk\Http;

use Middag\Demo\Helpdesk\Entity\Ticket;
use Middag\Demo\Helpdesk\Persistence\Repository\TicketRepository;
use Middag\Demo\Helpdesk\Security\AccessCapability;
use Middag\Framework\Http\Attribute\Auth;
use Middag\Framework\Http\Controller\AbstractController;
use Middag\Framework\Kernel\Contract\HookManagerInterface;
use Middag\Ui\Page\PageBuilder;
use Middag\Ui\Region\Fragment;
use Middag\Ui\Region\RegionBuilder;
use Middag\Ui\Shared\Enum\NotificationLevel;
use Middag\Ui\Shared\Enum\ValueFormat;
use Middag\Ui\Shared\ValueObject\Notification;
use Middag\Ui\Table\Column;
use Middag\Ui\Table\TableConfig;
use Middag\Ui\Table\TableDisplayOptions;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Validates the middag-io/ui 0.6.0 contract end-to-end from a standalone host.
 *
 *  - GET /ui/page     emits a full PageContract (shell + region + blocks + notification).
 *  - GET /ui/fragment emits a partial Fragment (kind=table + notification).
 *
 * page() also routes the serialized contract through the `demo.ui.page` FILTER
 * hook, proving a host can transform page props before they hit the wire.
 */
#[Auth(capabilities: [AccessCapability::KEY])]
final class UiController extends AbstractController
{
    public function __construct(
        private readonly HookManagerInterface $hooks,
        private readonly TicketRepository $tickets,
    ) {}

    #[Route('/ui/page', name: 'ui.page', methods: ['GET'])]
    public function page(): JsonResponse
    {
        $rows = array_map(
            static fn (Ticket $ticket): array => [
                'subject' => (string) $ticket->subject,
                'status' => (string) $ticket->status,
                'created' => $ticket->createdAt ? date('Y-m-d', (int) $ticket->createdAt) : '',
            ],
            $this->tickets->newestIdFirst(),
        );

        $contract = PageBuilder::page('demo.ui-sample')
            ->shell('basic')
            ->title('Ticket dashboard')
            ->subtitle('Standalone demo — ui 0.6.0 full PageContract')
            ->region('content', function (RegionBuilder $region) use ($rows): void {
                $region->metricCard('ticket_count', count($rows), 'Tickets', icon: 'inbox');
                $region->denseTable('tickets', [
                    ['key' => 'subject', 'label' => 'Subject'],
                    ['key' => 'status', 'label' => 'Status'],
                    ['key' => 'created', 'label' => 'Created', 'format' => ValueFormat::Date->value],
                ], $rows);
            })
            ->notifySuccess('Dashboard rendered from the ui 0.6.0 contract', 'OK')
            ->build();

        // FILTER hook transforms the emitted page props (rewrites page.subtitle).
        /** @var array<string, mixed> $payload */
        $payload = (array) json_decode((string) json_encode($contract), true);

        /** @var array<string, mixed> $payload */
        $payload = $this->hooks->applyFilters('demo.ui.page', $payload);

        return JsonResponse::fromJsonString((string) json_encode($payload));
    }

    #[Route('/ui/fragment', name: 'ui.fragment', methods: ['GET'])]
    public function fragment(): JsonResponse
    {
        $table = new TableConfig(
            columns: [
                new Column(key: 'subject', label: 'Subject', sortable: true, searchable: true),
                new Column(key: 'created', label: 'Created', format: ValueFormat::Date),
            ],
            options: new TableDisplayOptions(
                perPage: 25,
                sortColumn: 'created',
                sortDirection: 'desc',
                selectable: true,
                searchable: true,
            ),
        );

        $count = $this->tickets->countAll();

        $fragment = Fragment::table($table)
            ->withNotifications(new Notification(NotificationLevel::Info, sprintf('%d ticket(s) in store', $count)));

        return JsonResponse::fromJsonString((string) json_encode($fragment));
    }
}
