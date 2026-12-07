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

namespace Middag\Demo\Helpdesk\Tests\Shells\Moodle;

use advanced_testcase;
use Middag\Demo\Helpdesk\Security\AccessCapability;
use Middag\Demo\Helpdesk\Security\SuperviseCapability;
use Middag\Demo\Helpdesk\Shell\Moodle\Kernel;
use Middag\Framework\Http\HttpKernelFactory;
use Middag\Framework\Http\Security\AccessRequirementReader;
use Middag\Framework\Http\Security\RouteAccessReport;
use Middag\Framework\Http\Security\RouteAccessRow;
use PHPUnit\Framework\Attributes\CoversNothing;
use Symfony\Component\Routing\RouteCollection;

/**
 * The five assertions of DEMO-002 ("Access declarations") over the compiled
 * routes of the installed plugin's own kernel, read with RouteAccessReport as
 * the gate reads them: no route depends on the default, none is CSRF-exempt,
 * the only public route is `help.index` (GET), every other route is
 * `login+capability`, and every key is a definition of domain/Security.
 *
 * Runs in Moodle's PHPUnit against the installed plugin, never in the root
 * suite (phpunit.xml excludes it).
 *
 * @internal
 */
#[CoversNothing]
final class AccessDeclarationsTest extends advanced_testcase
{
    public function testNoRouteHasTheDefaultSource(): void
    {
        self::assertSame([], $this->names(array_filter($this->rows(), static fn (RouteAccessRow $row): bool => $row->dependsOnTheDefault())));
    }

    public function testNoRouteIsCsrfExempt(): void
    {
        self::assertSame([], $this->names(array_filter($this->rows(), static fn (RouteAccessRow $row): bool => $row->isCsrfExempt())));
    }

    public function testTheOnlyPublicRouteIsTheHelpPage(): void
    {
        $public = [];

        foreach ($this->rows() as $row) {
            if ($row->access === 'public') {
                foreach ($row->methods ?: ['ANY'] as $method) {
                    $public[] = $row->name . ' ' . $method;
                }
            }
        }

        self::assertSame(['help.index GET'], $public);
    }

    public function testEveryOtherRouteNamesACapability(): void
    {
        self::assertSame([], $this->names(array_filter($this->rows(), static fn (RouteAccessRow $row): bool => $row->access !== 'public' && $row->access !== 'login+capability')));
    }

    public function testEveryCapabilityKeyIsADefinition(): void
    {
        $unknown = [];

        foreach ($this->rows() as $row) {
            foreach (array_diff($row->capabilities, [AccessCapability::KEY, SuperviseCapability::KEY]) as $key) {
                $unknown[] = $row->name . ': ' . $key;
            }
        }

        self::assertSame([], $unknown);
    }

    /**
     * @return list<RouteAccessRow>
     */
    private function rows(): array
    {
        $routes = Kernel::get(RouteCollection::class);
        $reader = Kernel::get(HttpKernelFactory::ACCESS_READER_ID);
        self::assertInstanceOf(RouteCollection::class, $routes);
        self::assertInstanceOf(AccessRequirementReader::class, $reader);

        $rows = array_values(RouteAccessReport::fromRoutes($routes, $reader, authenticatorBound: true, sessionBound: true));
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
