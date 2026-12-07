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

namespace Middag\Demo\Helpdesk\Tests\Shells\WordPress;

use Middag\Demo\Helpdesk\Security\AccessCapability;
use Middag\Demo\Helpdesk\Security\SuperviseCapability;
use Middag\Demo\Helpdesk\Shell\WordPress\Kernel;
use Middag\Framework\Http\Security\RouteAccessRow;
use Middag\WordPress\Http\Routing\WpRouteAccessReport;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The five assertions of DEMO-002, "Access declarations", over the routes of
 * the installed artifact on WordPress: the admin routes, the front route and
 * the REST routes the plugin registered, read by the adapter's
 * WpRouteAccessReport (WP-008, rule 27), one row per route and method.
 *
 * @internal
 */
#[CoversNothing]
final class AccessDeclarationsTest extends TestCase
{
    #[Test]
    public function noRouteHasTheDefaultSource(): void
    {
        self::assertSame([], $this->names(array_filter($this->rows(), static fn (RouteAccessRow $row): bool => $row->dependsOnTheDefault())));
    }

    #[Test]
    public function noRouteIsCsrfExempt(): void
    {
        self::assertSame([], $this->names(array_filter($this->rows(), static fn (RouteAccessRow $row): bool => $row->isCsrfExempt())));
    }

    #[Test]
    public function theOnlyPublicRouteIsTheHelpPage(): void
    {
        $public = [];

        foreach ($this->rows() as $row) {
            if ($row->access === 'public') {
                foreach ($row->methods ?: ['ANY'] as $method) {
                    $public[] = $row->name . ' ' . $method;
                }
            }
        }

        // The report names a route with its surface: the help page is public
        // as the plugin's one front route only.
        self::assertSame(['front:help.index GET'], $public);
    }

    #[Test]
    public function everyOtherRouteNamesACapability(): void
    {
        self::assertSame([], $this->names(array_filter($this->rows(), static fn (RouteAccessRow $row): bool => $row->access !== 'public' && $row->access !== 'login+capability')));
    }

    #[Test]
    public function everyCapabilityKeyIsADefinition(): void
    {
        $unknown = [];

        foreach ($this->rows() as $row) {
            foreach (array_diff($row->capabilities, [AccessCapability::KEY, SuperviseCapability::KEY]) as $key) {
                $unknown[] = $row->name . ': ' . $key;
            }
        }

        self::assertSame([], $unknown);
    }

    #[Test]
    public function theRestMountIsInTheReport(): void
    {
        $rest = array_filter($this->rows(), static fn (RouteAccessRow $row): bool => str_contains($row->path, Kernel::COMPONENT . '/v1'));

        self::assertNotSame([], $rest, 'the REST routes of ' . Kernel::COMPONENT . '/v1 are reported');
    }

    /**
     * @return list<RouteAccessRow>
     */
    private function rows(): array
    {
        // The REST routes register on rest_api_init, which a plain load of
        // WordPress does not fire.
        rest_get_server();
        $report = Kernel::get(WpRouteAccessReport::class);
        self::assertInstanceOf(WpRouteAccessReport::class, $report);

        $rows = $report->rows();
        self::assertNotSame([], $rows);

        return $rows;
    }

    /**
     * @param array<RouteAccessRow> $rows
     *
     * @return list<string>
     */
    private function names(array $rows): array
    {
        return array_values(array_map(static fn (RouteAccessRow $row): string => $row->name . ' (' . $row->access . ', ' . $row->source . ', csrf ' . $row->csrf . ')', $rows));
    }
}
