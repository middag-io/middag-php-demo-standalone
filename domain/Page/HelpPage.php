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

namespace Middag\Demo\Helpdesk\Page;

use Middag\Ui\Page\AbstractPage;
use Middag\Ui\Page\Contract\PageContractInterface;
use Middag\Ui\Page\PageBuilder;
use Middag\Ui\Region\RegionBuilder;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The help page as a page class (AbstractPage): its slug and its contract live
 * together, and HelpController only renders build(). Its links come from the
 * router by route name; a quick link to a page the host does not serve (the
 * Moodle plugin has no coverage page) is left out.
 */
final class HelpPage extends AbstractPage
{
    public const SLUG = 'help';

    public function __construct(
        private readonly UrlGeneratorInterface $urls,
    ) {}

    public function build(): PageContractInterface
    {
        return PageBuilder::page('demo.help')
            ->shell('immersive')
            ->layout('stack')
            ->title('Help & walkthrough')
            ->subtitle('What this demo proves, and where to look')
            ->region('content', function (RegionBuilder $region): void {
                $region->markdownPanel('readme', $this->walkthroughMarkdown());

                // empty_state via generic block() → object-shaped cta {label, href}.
                $region->block('empty_state', 'getting_started', [
                    'variant' => 'first_use',
                    'icon' => 'sparkles',
                    'description' => 'New here? Open your first ticket to watch the form pipeline, dual-ORM writes and async SLA escalation in action.',
                    'cta' => ['label' => 'Open a ticket', 'href' => $this->urls->generate('tickets.new')],
                ]);

                $region->actionGrid('links', array_values(array_filter([
                    $this->link('go-dashboard', 'Dashboard', 'SLA health, metrics and the ticket trend chart.', 'Open dashboard', 'layout-dashboard', 'dashboard.index', 'primary'),
                    $this->link('go-tickets', 'Tickets', 'The queue: hand-built cell renderers + the form pipeline.', 'Open tickets', 'inbox', 'tickets.index', 'secondary'),
                    $this->link('go-parity', 'Dual-ORM parity', 'The same dataset read the data-mapper and active-record ways.', 'Open parity', 'columns', 'parity.index', 'secondary'),
                    $this->link('go-coverage', 'Coverage', 'The CI-enforced surface manifest + the catalogued gaps.', 'Open coverage', 'shield-check', 'coverage.index', 'secondary'),
                ])));
            })
            ->build();
    }

    /**
     * One canonical action_grid item (Action shape + card title/description)
     * linking to a named route, or null when the host does not serve the route.
     *
     * @return null|array<string, mixed>
     */
    private function link(string $id, string $title, string $description, string $label, string $icon, string $route, string $intent): ?array
    {
        try {
            $href = $this->urls->generate($route);
        } catch (RouteNotFoundException) {
            return null;
        }

        return [
            'id' => $id,
            'title' => $title,
            'description' => $description,
            'label' => $label,
            'icon' => $icon,
            'intent' => $intent,
            'target' => ['kind' => 'link', 'href' => $href],
        ];
    }

    private function walkthroughMarkdown(): string
    {
        return "## Help-desk reference demo\n\n"
            . 'A support desk built to prove the **free** middag-io surface end-to-end, '
            . "so the Moodle and WordPress adapters inherit a de-risked contract.\n\n"
            . "### What each page proves\n\n"
            . "- **Dashboard** — `dashboard` layout, metric cards, a status_strip and a `chart` block.\n"
            . "- **Tickets** — hand-built `dense_table` cell renderers; the form pipeline (entity pickers, conditional fields); the rich detail page (status lifecycle + tabbed detail/activity/SLA).\n"
            . "- **Agents** — `sidebar` layout with a capability-gated supervisor view.\n"
            . "- **Customers** — the `card_grid` block.\n"
            . "- **Dual-ORM parity** — the same dataset read two ways, asserted identical.\n"
            . "- **Coverage** — the CI-enforced manifest mapping every covered symbol to its proof route, plus the catalogued gaps.\n\n"
            . "### Run it\n\n"
            . "Each target (standalone, Moodle, WordPress) has its build and install steps in the repository README and its shell README.\n\n"
            . 'Standalone logins: `demo@middag.io` (supervisor) or `agent@middag.io` (no supervisor capability). '
            . 'No password is fixed: it comes from `DEMO_USER_PASSWORD`, or `seed:demo` prints the one it generated. '
            . "On Moodle and WordPress, sign in with a site account that holds the plugin's capabilities.";
    }
}
