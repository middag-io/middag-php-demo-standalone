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

use Middag\Demo\Helpdesk\Entity\Customer;
use Middag\Demo\Helpdesk\Http\Concerns\RendersPages;
use Middag\Demo\Helpdesk\Persistence\Repository\CustomerRepository;
use Middag\Demo\Helpdesk\Security\AccessCapability;
use Middag\Framework\Http\Attribute\Auth;
use Middag\Framework\Http\Controller\AbstractController;
use Middag\Framework\Http\Inertia\InertiaResponse;
use Middag\Ui\Page\PageBuilder;
use Middag\Ui\Region\RegionBuilder;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Help-desk customers — the `card_grid` block showcase.
 *
 * Reporters reached the data-mapper way (CustomerRepository). The default
 * card_grid variant takes the card title from each row's `name` and renders the
 * remaining columns (email/company/phone) as labelled fields; an emptyState (with
 * a "file the first ticket" CTA) covers the zero-row case.
 */
#[Auth(capabilities: [AccessCapability::KEY])]
final class CustomerController extends AbstractController
{
    use RendersPages;

    public function __construct(
        private readonly CustomerRepository $customers,
    ) {}

    #[Route('/customers', name: 'customers.index', methods: ['GET'])]
    public function index(): InertiaResponse
    {
        $customers = $this->customers->latest();
        $withOpenTickets = \count($this->customers->withOpenTickets());

        $rows = array_map(
            static function (Customer $c): array {
                $d = $c->toArray();

                return [
                    'id' => (int) $d['id'],
                    'name' => (string) $d['name'],
                    'email' => (string) $d['email'],
                    'company' => (string) ($d['company'] ?? '—'),
                    'phone' => (string) ($d['phone'] ?? '—'),
                ];
            },
            $customers,
        );

        $columns = [
            ['key' => 'email', 'label' => 'Email'],
            ['key' => 'company', 'label' => 'Company'],
            ['key' => 'phone', 'label' => 'Phone'],
        ];

        $contract = PageBuilder::page('demo.customers')
            ->shell('basic')
            ->layout('stack')
            ->title('Customers')
            ->subtitle('Reporters — data-mapper read rendered as a card_grid')
            ->region('content', function (RegionBuilder $region) use ($columns, $rows, $withOpenTickets): void {
                $region->metricCard('customer_count', count($rows), 'Customers', icon: 'building');
                $region->metricCard('with_open_tickets', $withOpenTickets, 'With open tickets', icon: 'inbox');
                $region->cardGrid('customers', $columns, $rows, null, [
                    'emptyState' => [
                        'icon' => 'building',
                        'title' => 'No customers yet',
                        'description' => 'Customers are created with their first ticket.',
                        'cta' => ['label' => 'Open a ticket', 'href' => $this->generateUrl('tickets.new')],
                    ],
                ]);
            })
            ->build();

        return $this->page($contract);
    }
}
