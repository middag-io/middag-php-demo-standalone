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
use Middag\Demo\Helpdesk\Http\Concerns\GeneratesRouteTemplates;
use Middag\Demo\Helpdesk\Http\Concerns\MapsEntityLabels;
use Middag\Demo\Helpdesk\Http\Concerns\RendersPages;
use Middag\Demo\Helpdesk\Persistence\Repository\AgentRepository;
use Middag\Demo\Helpdesk\Persistence\Repository\CustomerRepository;
use Middag\Demo\Helpdesk\Persistence\Repository\TicketRepository;
use Middag\Demo\Helpdesk\Security\AccessCapability;
use Middag\Framework\Http\Attribute\Auth;
use Middag\Framework\Http\Controller\AbstractController;
use Middag\Framework\Http\Inertia\InertiaResponse;
use Middag\Ui\Block\ChartSeries;
use Middag\Ui\Page\PageBuilder;
use Middag\Ui\Region\RegionBuilder;
use Middag\Ui\Shared\Enum\ChartType;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Help-desk dashboard — the `dashboard` layout showcase.
 *
 * The demo's landing page (promoted to `/` when demo_tasks is retired). Reads the
 * whole ticket set the active-record way and the agent/customer names the
 * data-mapper way (dual-ORM in one request), then emits the four dashboard-only
 * surfaces: four metric_cards, a status_strip (SLA health, with the auto-derived
 * health-score ring via the generic block() escape hatch), a hand-built
 * `variant`-keyed dense_table of the open queue, and a `chart` block (the
 * ticket-creation trend, rendered by the free ChartBlock).
 */
#[Auth(capabilities: [AccessCapability::KEY])]
final class DashboardController extends AbstractController
{
    use GeneratesRouteTemplates;

    use RendersPages;

    use MapsEntityLabels;

    public function __construct(
        private readonly CustomerRepository $customers,
        private readonly AgentRepository $agents,
        private readonly TicketRepository $tickets,
    ) {}

    #[Route('/', name: 'dashboard.index', methods: ['GET'])]
    public function index(): InertiaResponse
    {
        $customerNames = $this->idLabelMap($this->customers->latest());
        $agentNames = $this->idLabelMap($this->agents->latest());

        $tickets = $this->tickets->latest();

        $open = array_values(array_filter(
            $tickets,
            static fn (Ticket $t): bool => !in_array((string) $t->status, ['resolved', 'closed'], true),
        ));
        $total = count($tickets);
        $resolved = $total - count($open);
        $highUrgent = count(array_filter(
            $open,
            static fn (Ticket $t): bool => in_array((string) $t->priority, ['high', 'urgent'], true),
        ));

        $csat = array_values(array_filter(
            array_map(static fn (Ticket $t): ?int => $t->satisfaction !== null ? (int) $t->satisfaction : null, $tickets),
            static fn (?int $v): bool => $v !== null,
        ));
        $avgCsat = $csat !== [] ? (string) round(array_sum($csat) / count($csat), 1) : '—';

        // status_strip "SLA health": open counts per priority tier, plus the
        // auto-derived score ring (% of tickets already resolved), each item
        // coloured by its `tone`.
        $openByPriority = [];
        foreach ($open as $t) {
            $openByPriority[(string) $t->priority] = ($openByPriority[(string) $t->priority] ?? 0) + 1;
        }
        $strip = [
            ['key' => 'urgent', 'label' => 'Urgent open', 'value' => (string) ($openByPriority['urgent'] ?? 0), 'tone' => 'danger'],
            ['key' => 'high', 'label' => 'High open', 'value' => (string) ($openByPriority['high'] ?? 0), 'tone' => 'warning'],
            ['key' => 'normal', 'label' => 'Normal open', 'value' => (string) ($openByPriority['normal'] ?? 0), 'tone' => 'info'],
            ['key' => 'low', 'label' => 'Low open', 'value' => (string) ($openByPriority['low'] ?? 0), 'tone' => 'neutral'],
        ];
        $score = $total > 0 ? (int) round($resolved / $total * 100) : 0;

        $rows = array_map(
            static fn (Ticket $t): array => [
                'id' => (int) $t->getId(),
                'subject' => (string) $t->subject,
                'status' => (string) $t->status,
                'priority' => (string) $t->priority,
                'customer' => $customerNames[(int) $t->customerId] ?? '—',
                'agent' => $t->agentId !== null ? ($agentNames[(int) $t->agentId] ?? '—') : 'Unassigned',
                'created' => $t->createdAt ? date('Y-m-d', (int) $t->createdAt) : '',
            ],
            $open,
        );

        $trend = $this->createdTrend($tickets, 14);

        $page = PageBuilder::page('demo.dashboard')
            ->shell('basic')
            ->layout('dashboard')
            ->title('Help-desk dashboard')
            ->subtitle('SLA health, queue metrics and the ticket trend — dual-ORM reads')
            // metrics region: the dashboard layout grids these as a StatRow (4-up),
            // unwrapped — content blocks instead get a per-block Card. Keeping the
            // metric_cards out of `content` is what stops the double-card wrap.
            ->region('metrics', function (RegionBuilder $region) use ($total, $open, $highUrgent, $avgCsat): void {
                $region->metricCard('total', $total, 'Total tickets', icon: 'inbox');
                $region->metricCard('open', count($open), 'Open', icon: 'folder-open');
                $region->metricCard('urgent', $highUrgent, 'High / urgent open', icon: 'flame');
                $region->metricCard('csat', $avgCsat, 'Avg CSAT', icon: 'star');
            })
            ->region('content', function (RegionBuilder $region) use ($strip, $score, $rows, $trend): void {
                // status_strip with the score ring.
                $region->statusStrip('sla_health', $strip, score: $score);

                // chart block — the trend, rendered by the free ChartBlock.
                $region->chart('trend', ChartType::Bar, [new ChartSeries('created', 'Created')], 'date', $trend);

                $region->denseTable('open_tickets', [
                    ['key' => 'subject', 'label' => 'Subject'],
                    ['key' => 'status', 'label' => 'Status', 'variant' => 'status'],
                    ['key' => 'priority', 'label' => 'Priority', 'variant' => 'badge'],
                    ['key' => 'customer', 'label' => 'Customer'],
                    ['key' => 'agent', 'label' => 'Assignee'],
                    ['key' => 'created', 'label' => 'Created', 'variant' => 'timestamp'],
                ], $rows, ['rowHref' => $this->routeTemplate('tickets.show')], ['clientSide' => true]);
            });

        $contract = $page->build();

        return $this->page($contract);
    }

    /**
     * Tickets created per day over the last $days days, shaped as chart rows: one
     * row per day with the `date` categoryKey field plus the `created` series field
     * (the {@see ChartSeries} key passed to `RegionBuilder::chart()`).
     *
     * @param list<Ticket> $tickets
     *
     * @return list<array{date: string, created: float}>
     */
    private function createdTrend(array $tickets, int $days): array
    {
        $today = (int) (floor(time() / 86400) * 86400);
        $counts = [];
        for ($i = $days - 1; $i >= 0; --$i) {
            $dayStart = $today - ($i * 86400);
            $counts[date('Y-m-d', $dayStart)] = 0;
        }

        foreach ($tickets as $t) {
            $day = date('Y-m-d', (int) $t->createdAt);
            if (isset($counts[$day])) {
                ++$counts[$day];
            }
        }

        $rows = [];
        foreach ($counts as $ymd => $count) {
            // $ymd is the 'Y-m-d' key built above: its last five characters are the label.
            $rows[] = ['date' => substr((string) $ymd, 5), 'created' => (float) $count];
        }

        return $rows;
    }
}
