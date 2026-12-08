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

use InvalidArgumentException;
use Middag\Demo\Helpdesk\Shell\WordPress\Kernel;
use Middag\Demo\Helpdesk\Shell\WordPress\Routing\AdminUrlGenerator;
use Middag\WordPress\Http\Routing\WpRouter;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The wp-admin URLs of the help desk: `page` names the plugin's screen and
 * `route` the domain path, and a table's state rides under its block key
 * (UI-004) beside them, so `page` is always the plugin's slug, and the route
 * is encoded whole, the form of WordPress's canonical admin URL. A route that
 * would write a top-level `page` or `route` is refused.
 *
 * @internal
 */
#[CoversNothing]
final class AdminUrlGeneratorTest extends TestCase
{
    #[Test]
    public function aTableStateRidesUnderItsBlockKeyBesideTheScreenAndTheRoute(): void
    {
        $url = $this->generator()->generate('tickets.index', ['tickets' => ['page' => '2', 'sort' => 'subject', 'filter' => ['status' => ['new', 'closed']]]]);
        $query = (string) parse_url($url, PHP_URL_QUERY);
        parse_str($query, $arguments);

        self::assertStringStartsWith(admin_url('admin.php?page=' . Kernel::COMPONENT . '&route=%2Ftickets&'), $url);
        self::assertSame(Kernel::COMPONENT, $arguments['page'] ?? null);
        self::assertSame('/tickets', $arguments['route'] ?? null);
        self::assertSame(['page' => '2', 'sort' => 'subject', 'filter' => ['status' => ['new', 'closed']]], $arguments['tickets'] ?? null);
    }

    #[Test]
    public function aRouteWithoutQueryNamesOnlyTheScreenAndTheRoute(): void
    {
        self::assertSame(admin_url('admin.php?page=' . Kernel::COMPONENT . '&route=%2Ftickets%2F7'), $this->generator()->generate('tickets.show', ['id' => 7]));
    }

    #[Test]
    public function aTopLevelPageOrRouteParameterIsRefused(): void
    {
        foreach (['page', 'route'] as $reserved) {
            try {
                $this->generator()->generate('tickets.index', [$reserved => '2']);
                self::fail('a top-level "' . $reserved . '" is refused');
            } catch (InvalidArgumentException $exception) {
                self::assertStringContainsString('"' . $reserved . '"', $exception->getMessage());
            }
        }
    }

    private function generator(): AdminUrlGenerator
    {
        $router = Kernel::get(WpRouter::class);
        self::assertInstanceOf(WpRouter::class, $router);

        return new AdminUrlGenerator($router);
    }
}
