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

namespace Middag\Demo\Helpdesk\Tests\Http;

use Middag\Demo\Helpdesk\Http\TableState;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The typed read of a table's state under its block key (UI-004): integers
 * clamped, a sort and a direction from their closed lists, a trimmed search,
 * and filters whose field matches the pattern and whose value is a string or
 * a list of strings. Anything else is dropped.
 *
 * @internal
 */
#[CoversClass(TableState::class)]
final class TableStateTest extends TestCase
{
    private const array SORTABLE = ['subject', 'created'];

    #[Test]
    public function aValidStateIsReadAsSent(): void
    {
        $state = TableState::read([
            'page' => '3',
            'per_page' => '20',
            'sort' => 'subject',
            'direction' => 'asc',
            'search' => '  printer  ',
            'filter' => ['status' => 'open', 'priority' => ['high', 'urgent']],
        ], self::SORTABLE, 10, 50);

        self::assertSame(3, $state->page);
        self::assertSame(20, $state->perPage);
        self::assertSame('subject', $state->sort);
        self::assertSame('asc', $state->direction);
        self::assertSame('printer', $state->search);
        self::assertSame(['status' => ['open'], 'priority' => ['high', 'urgent']], $state->filters);
    }

    #[Test]
    public function anEmptyStateIsTheDefault(): void
    {
        $state = TableState::read([], self::SORTABLE, 10, 50);

        self::assertSame([1, 10, null, null, '', []], [$state->page, $state->perPage, $state->sort, $state->direction, $state->search, $state->filters]);
    }

    /**
     * @param array<mixed> $raw
     */
    #[Test]
    #[DataProvider('integers')]
    public function pageAndPageSizeAreIntegersClampedToTheirRange(array $raw, int $page, int $perPage): void
    {
        $state = TableState::read($raw, self::SORTABLE, 10, 50);

        self::assertSame([$page, $perPage], [$state->page, $state->perPage]);
    }

    /** @return iterable<string, array{array<mixed>, int, int}> */
    public static function integers(): iterable
    {
        yield 'zero is page 1 and the smallest size' => [['page' => '0', 'per_page' => '0'], 1, 1];

        yield 'past the maximum size' => [['per_page' => '9999'], 1, 50];

        yield 'negative' => [['page' => '-2', 'per_page' => '-5'], 1, 10];

        yield 'not a number' => [['page' => 'x', 'per_page' => '2e3'], 1, 10];

        yield 'an array' => [['page' => ['2'], 'per_page' => ['5']], 1, 10];

        yield 'too long to be a page' => [['page' => '99999999999999999999'], 1, 10];
    }

    #[Test]
    public function aSortOutsideTheListAndAnUnknownDirectionAreDropped(): void
    {
        $state = TableState::read(['sort' => 'password_hash', 'direction' => 'sideways'], self::SORTABLE, 10, 50);
        self::assertNull($state->sort);
        self::assertNull($state->direction);

        $array = TableState::read(['sort' => ['subject'], 'direction' => ['asc'], 'search' => ['x']], self::SORTABLE, 10, 50);
        self::assertNull($array->sort);
        self::assertNull($array->direction);
        self::assertSame('', $array->search);
    }

    #[Test]
    public function theSearchIsTrimmedAndCapped(): void
    {
        $state = TableState::read(['search' => '  ' . str_repeat('a', 300) . '  '], self::SORTABLE, 10, 50);

        self::assertSame(str_repeat('a', 100), $state->search);
    }

    #[Test]
    public function filtersKeepOnlyValidFieldsAndStringValues(): void
    {
        $state = TableState::read(['filter' => [
            'status' => ['new', 'closed'],
            'priority' => 'high',
            'bad-field' => 'x',
            'empty' => '',
            'nested' => [['a']],
            'map' => ['a' => 'b'],
            'mixed' => ['ok', 3, ''],
            0 => 'numeric',
        ]], self::SORTABLE, 10, 50);

        self::assertSame(['status' => ['new', 'closed'], 'priority' => ['high'], 'mixed' => ['ok']], $state->filters);

        self::assertSame([], TableState::read(['filter' => 'status'], self::SORTABLE, 10, 50)->filters);
    }
}
