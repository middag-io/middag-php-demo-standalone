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
use Middag\Demo\Helpdesk\Http\Concerns\RendersPages;
use Middag\Demo\Helpdesk\Persistence\Repository\TicketRepository;
use Middag\Demo\Helpdesk\Security\AccessCapability;
use Middag\Framework\Http\Attribute\Auth;
use Middag\Framework\Http\Controller\AbstractController;
use Middag\Framework\Http\Inertia\InertiaResponse;
use Middag\Framework\Persistence\Contract\EntityTypeRegistryInterface;
use Middag\Ui\Block\BlockBuilder;
use Middag\Ui\Page\PageBuilder;
use Middag\Ui\Page\Tab;
use Middag\Ui\Region\RegionBuilder;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Dual-ORM parity proof — the same "tickets by status" dataset read two ways.
 *
 * Both reads run in TicketRepository: the active-record one through the
 * ticket model's ModelQuery (countByStatusThroughModel(), hydrating each
 * ticket), the data-mapper one through the repository's QueryBuilder seam
 * (countByStatusThroughQueryBuilder(), an aggregate count). Both hit the
 * one SQLite `helpdesk_tickets` table. The page renders each read in a tabs block,
 * a side-by-side parity dense_table (with a boolean `match` cell), and a
 * markdown_panel showing the two query sources, and a dense_table of the entity
 * types the models declare (read from the entity-type registry). CoverageManifestTest asserts the
 * two count sets are identical — parity, not just coexistence.
 */
#[Auth(capabilities: [AccessCapability::KEY])]
final class ParityController extends AbstractController
{
    use RendersPages;

    public function __construct(
        private readonly TicketRepository $tickets,
        private readonly EntityTypeRegistryInterface $entityTypes,
    ) {}

    #[Route('/parity', name: 'parity.index', methods: ['GET'])]
    public function index(): InertiaResponse
    {
        $statuses = Ticket::STATUSES;

        // Active-record read path (ModelQuery): one count per status.
        $activeRecord = [];
        foreach ($statuses as $status) {
            $activeRecord[$status] = $this->tickets->countByStatusThroughModel($status);
        }

        // Data-mapper read path (QueryBuilder query seam): the same counts.
        $dataMapper = [];
        foreach ($statuses as $status) {
            $dataMapper[$status] = $this->tickets->countByStatusThroughQueryBuilder($status);
        }

        $dmRows = array_map(static fn (string $s): array => ['status' => $s, 'count' => $dataMapper[$s]], $statuses);
        $arRows = array_map(static fn (string $s): array => ['status' => $s, 'count' => $activeRecord[$s]], $statuses);
        $parityRows = array_map(
            static fn (string $s): array => [
                'status' => $s,
                'data_mapper' => $dataMapper[$s],
                'active_record' => $activeRecord[$s],
                'match' => $dataMapper[$s] === $activeRecord[$s],
            ],
            $statuses,
        );

        $typeRows = [];
        foreach ($this->entityTypes->all() as $key => $type) {
            $typeRows[] = ['key' => $key, 'label' => $type->getLabel(), 'class' => $type->getEntityClass()];
        }

        $contract = PageBuilder::page('demo.parity')
            ->shell('basic')
            ->layout('stack')
            ->title('Dual-ORM parity')
            ->subtitle('Same dataset, two read paths — data-mapper QueryBuilder vs active-record Model')
            ->region('content', function (RegionBuilder $region) use ($dmRows, $arRows, $parityRows, $typeRows): void {
                $region->tabs('sources', [
                    new Tab('data_mapper', 'Data-mapper', [
                        BlockBuilder::denseTable('dm', [
                            ['key' => 'status', 'label' => 'Status', 'variant' => 'status'],
                            ['key' => 'count', 'label' => 'Tickets'],
                        ], $dmRows, [], ['clientSide' => true]),
                    ]),
                    new Tab('active_record', 'Active-record', [
                        BlockBuilder::denseTable('ar', [
                            ['key' => 'status', 'label' => 'Status', 'variant' => 'status'],
                            ['key' => 'count', 'label' => 'Tickets'],
                        ], $arRows, [], ['clientSide' => true]),
                    ]),
                ]);

                $region->denseTable('parity', [
                    ['key' => 'status', 'label' => 'Status', 'variant' => 'status'],
                    ['key' => 'data_mapper', 'label' => 'Data-mapper'],
                    ['key' => 'active_record', 'label' => 'Active-record'],
                    ['key' => 'match', 'label' => 'Match', 'variant' => 'boolean'],
                ], $parityRows, [], ['clientSide' => true]);

                $region->denseTable('entity_types', [
                    ['key' => 'key', 'label' => 'Entity type'],
                    ['key' => 'label', 'label' => 'Label'],
                    ['key' => 'class', 'label' => 'Class'],
                ], $typeRows, [], ['clientSide' => true]);

                $region->markdownPanel('query_sources', $this->querySourcesMarkdown());
            })
            ->build();

        return $this->page($contract);
    }

    private function querySourcesMarkdown(): string
    {
        return "### The two read paths\n\n"
            . "Both run inside `TicketRepository`:\n\n"
            . "**Active-record** (`countByStatusThroughModel()`: `ModelQuery`, hydrates `Ticket` models):\n\n"
            . "```php\n\$this->modelQuery()->where('status', \$status)->get();\n```\n\n"
            . "**Data-mapper** (`countByStatusThroughQueryBuilder()`: `QueryBuilder` repository seam, raw rows + aggregate):\n\n"
            . "```php\n\$this->query()\n"
            . "    ->where('status', Operator::Eq, \$status)\n    ->count();\n```\n\n"
            . 'Both hit the single `helpdesk_tickets` table; the parity table above '
            . 'asserts every status count matches.';
    }
}
