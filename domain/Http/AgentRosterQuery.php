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

use Middag\Ui\Table\Pagination;

/**
 * The agents index table state, read under the block key {@see self::KEY}
 * (UI-004) by {@see TableState}: the page, the page size, the sort direction
 * of the name column and the search.
 *
 * The roster is small, so the state is applied to the built rows in memory.
 * The name is the only sortable column; every other value is clamped or falls
 * back to its default, and the page is clamped to the last page of the rows.
 */
final readonly class AgentRosterQuery
{
    /** The block key CrudBuilder gives the roster table (the `agents` slug). */
    public const string KEY = 'agents';

    public const int DEFAULT_PER_PAGE = 25;

    public const int MAX_PER_PAGE = 100;

    public const string SORT_COLUMN = 'name';

    public const string DEFAULT_DIRECTION = 'asc';

    /** Row keys the search box matches. */
    private const array SEARCHABLE = ['name', 'role'];

    private function __construct(
        public int $page,
        public int $perPage,
        public string $direction,
        public string $search,
    ) {}

    /**
     * @param array<mixed> $state the parameters under the block key
     */
    public static function fromState(array $state): self
    {
        $table = TableState::read($state, [self::SORT_COLUMN], self::DEFAULT_PER_PAGE, self::MAX_PER_PAGE);

        return new self(
            $table->page,
            $table->perPage,
            $table->sort !== null && $table->direction !== null ? $table->direction : self::DEFAULT_DIRECTION,
            $table->search,
        );
    }

    /**
     * Filter, sort and slice the rows to the requested page, clamped to the
     * last page. The applied sort is returned with them so the table renders
     * it as the active one.
     *
     * @param list<array<string, mixed>> $rows
     *
     * @return array{rows: list<array<string, mixed>>, pagination: Pagination, sort: array{column: string, direction: 'asc'|'desc'}}
     */
    public function apply(array $rows): array
    {
        $matching = array_values(array_filter($rows, $this->matches(...)));
        usort($matching, fn (array $a, array $b): int => $this->direction === 'asc'
            ? strcasecmp((string) $a[self::SORT_COLUMN], (string) $b[self::SORT_COLUMN])
            : strcasecmp((string) $b[self::SORT_COLUMN], (string) $a[self::SORT_COLUMN]));
        $page = min($this->page, max(1, (int) ceil(\count($matching) / $this->perPage)));

        return [
            'rows' => \array_slice($matching, ($page - 1) * $this->perPage, $this->perPage),
            'pagination' => Pagination::of($page, $this->perPage, \count($matching)),
            'sort' => ['column' => self::SORT_COLUMN, 'direction' => $this->direction === 'desc' ? 'desc' : 'asc'],
        ];
    }

    /**
     * @param array<string, mixed> $row
     */
    private function matches(array $row): bool
    {
        if ($this->search === '') {
            return true;
        }

        foreach (self::SEARCHABLE as $key) {
            if (mb_stripos((string) ($row[$key] ?? ''), $this->search) !== false) {
                return true;
            }
        }

        return false;
    }
}
