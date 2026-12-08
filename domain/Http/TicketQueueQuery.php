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

use Middag\Ui\Shared\Enum\FilterType;
use Middag\Ui\Table\FilterDefinition;
use Middag\Ui\Table\Pagination;

/**
 * The ticket queue's server-side table state, read under the block key
 * {@see self::KEY} (UI-004) by {@see TableState}: the page, the page size, the
 * sort and direction, the search, and the `status` and `priority` filters (a
 * multiselect arrives as a list).
 *
 * Every value is validated against a closed list or clamped; anything else
 * falls back to the default, so a crafted URL cannot reach an arbitrary column.
 */
final readonly class TicketQueueQuery
{
    /** The block key of the queue table: the name its state lives under in the query string. */
    public const string KEY = 'tickets';

    public const int DEFAULT_PER_PAGE = 10;

    public const int MAX_PER_PAGE = 50;

    /** Table column key → ticket column. */
    private const array SORTABLE = [
        'subject' => 'subject',
        'status' => 'status',
        'channel' => 'channel',
        'created' => 'created_at',
    ];

    private const array FILTERS = [
        'status' => ['new', 'open', 'pending', 'resolved', 'closed'],
        'priority' => ['low', 'normal', 'high', 'urgent'],
    ];

    /**
     * @param array<string, list<string>> $filters applied filters, by key
     */
    private function __construct(
        public int $page,
        public int $perPage,
        public string $sort,
        public string $direction,
        public string $search,
        public array $filters,
    ) {}

    /**
     * @param array<mixed> $state the parameters under the block key
     */
    public static function fromState(array $state): self
    {
        $table = TableState::read($state, array_keys(self::SORTABLE), self::DEFAULT_PER_PAGE, self::MAX_PER_PAGE);

        $filters = [];
        foreach (self::FILTERS as $key => $allowed) {
            $values = array_values(array_intersect($allowed, $table->filters[$key] ?? []));
            if ($values !== []) {
                $filters[$key] = $values;
            }
        }

        return new self(
            $table->page,
            $table->perPage,
            $table->sort ?? 'created',
            $table->direction ?? 'desc',
            $table->search,
            $filters,
        );
    }

    /** The same state on the last page of `$total` rows, when the requested page is past it. */
    public function withinTotal(int $total): self
    {
        $last = max(1, (int) ceil($total / $this->perPage));

        return $this->page <= $last ? $this : new self($last, $this->perPage, $this->sort, $this->direction, $this->search, $this->filters);
    }

    /** The ticket column the sort key names; TicketRepository orders by it, then by id. */
    public function sortColumn(): string
    {
        return self::SORTABLE[$this->sort];
    }

    public function pagination(int $total): Pagination
    {
        return Pagination::of($this->page, $this->perPage, $total);
    }

    /**
     * @return list<FilterDefinition>
     */
    public static function filterDefinitions(): array
    {
        $definitions = [];
        foreach (self::FILTERS as $key => $values) {
            $definitions[] = new FilterDefinition(
                key: $key,
                label: ucfirst($key),
                type: FilterType::Select,
                options: array_map(static fn (string $value): array => ['value' => $value, 'label' => ucfirst($value)], $values),
            );
        }

        return $definitions;
    }

    /**
     * The `filters.applied` map of the table payload: one value as a string,
     * several as a list.
     *
     * @return array<string, list<string>|string>
     */
    public function appliedFilters(): array
    {
        return array_map(static fn (array $values): array|string => \count($values) === 1 ? $values[0] : $values, $this->filters);
    }
}
