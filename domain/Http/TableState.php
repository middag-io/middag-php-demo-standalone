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

/**
 * The typed read of a server-mode table's state, as the free DenseTableBlock
 * keeps it in the query string under the block key (UI-004):
 * `<key>[page]`, `<key>[per_page]`, `<key>[sort]`, `<key>[direction]`,
 * `<key>[search]` and `<key>[filter][<field>]`, a multiselect as
 * `<key>[filter][<field>][]`.
 *
 * Every value is type-checked and clamped: a page below 1 is 1, a page size
 * outside its range is clamped into it, a sort that names no sortable column
 * and a direction other than `asc`/`desc` fall back to the default, a search
 * is a trimmed string, and a filter keeps only the fields matching
 * `^[A-Za-z0-9_]+$` whose value is a string or a list of strings. Anything
 * else is dropped, so a crafted URL cannot fail the page or reach a column.
 */
final readonly class TableState
{
    private const int MAX_SEARCH_LENGTH = 100;

    private const string FIELD_PATTERN = '/^[A-Za-z0-9_]+$/';

    /**
     * @param array<string, list<string>> $filters the filter values, by field
     */
    private function __construct(
        public int $page,
        public int $perPage,
        public ?string $sort,
        public ?string $direction,
        public string $search,
        public array $filters,
    ) {}

    /**
     * @param array<mixed> $state      the parameters under the block key, as `$request->query->all('<key>')` returns them
     * @param list<string> $sortable   the column keys a sort may name
     * @param int          $perPage    the default page size
     * @param int          $maxPerPage the largest page size
     */
    public static function read(array $state, array $sortable, int $perPage, int $maxPerPage): self
    {
        $sort = \is_string($state['sort'] ?? null) && \in_array($state['sort'], $sortable, true) ? $state['sort'] : null;
        $direction = \in_array($state['direction'] ?? null, ['asc', 'desc'], true) ? (string) $state['direction'] : null;
        $search = \is_string($state['search'] ?? null) ? mb_substr(trim($state['search']), 0, self::MAX_SEARCH_LENGTH) : '';

        return new self(
            max(1, self::integer($state['page'] ?? null, 1)),
            min($maxPerPage, max(1, self::integer($state['per_page'] ?? null, $perPage))),
            $sort,
            $direction,
            $search,
            self::filters($state['filter'] ?? null),
        );
    }

    private static function integer(mixed $value, int $default): int
    {
        return \is_string($value) && ctype_digit($value) && \strlen($value) <= 9 ? (int) $value : $default;
    }

    /**
     * @return array<string, list<string>>
     */
    private static function filters(mixed $raw): array
    {
        if (!\is_array($raw)) {
            return [];
        }

        $filters = [];
        foreach ($raw as $field => $value) {
            if (!\is_string($field) || preg_match(self::FIELD_PATTERN, $field) !== 1) {
                continue;
            }
            $values = \is_string($value) ? [$value] : (\is_array($value) && array_is_list($value) ? $value : []);
            $values = array_values(array_filter($values, static fn (mixed $item): bool => \is_string($item) && $item !== ''));
            if ($values !== []) {
                $filters[$field] = $values;
            }
        }

        return $filters;
    }
}
