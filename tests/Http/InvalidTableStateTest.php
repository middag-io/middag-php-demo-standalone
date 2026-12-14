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

use Middag\Demo\Helpdesk\Http\AgentRosterQuery;
use Middag\Demo\Helpdesk\Http\TicketQueueQuery;
use Middag\Demo\Helpdesk\Shell\Standalone\Seed\UserSeeder;
use Middag\Demo\Helpdesk\Tests\Support\DemoTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * Every server-mode table reads its state as a map under its block key
 * (UI-004). A block key sent as anything else (`?tickets=x`, `?agents=x`) is a
 * malformed request, and each table answers it the same way: 400, with the
 * `http_error` code of the JSON envelope, for a JSON client and for an Inertia
 * visit alike. A wrong value inside the map is still dropped, never an error
 * (TicketContractTest, AgentContractTest). The other tables of the demo are
 * client-side: they read no state from the query string, so their key is
 * ignored.
 *
 * @internal
 */
#[CoversNothing]
final class InvalidTableStateTest extends DemoTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->signIn(UserSeeder::SUPERVISOR_EMAIL);
    }

    #[Test]
    #[DataProvider('serverTables')]
    public function aBlockKeyThatIsNotAMapIs400ForAJsonClient(string $path, string $key): void
    {
        $response = $this->handle('GET', $path . '?' . $key . '=x', [], ['HTTP_ACCEPT' => 'application/json']);

        self::assertSame(400, $response->getStatusCode());
        $body = $this->json($response);
        self::assertFalse($body['success']);
        self::assertSame('http_error', $body['error']);
    }

    #[Test]
    #[DataProvider('serverTables')]
    public function aBlockKeyThatIsNotAMapIs400ForAnInertiaVisit(string $path, string $key): void
    {
        $response = $this->handle('GET', $path . '?' . $key . '=x', [], ['HTTP_X_INERTIA' => 'true']);

        self::assertSame(400, $response->getStatusCode());
    }

    #[Test]
    #[DataProvider('serverTables')]
    public function aMapUnderTheBlockKeyIsServed(string $path, string $key): void
    {
        $response = $this->handle('GET', $path . '?' . $key . '[filter]=x&' . $key . '[page]=x', [], ['HTTP_X_INERTIA' => 'true']);

        self::assertSame(200, $response->getStatusCode());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function serverTables(): iterable
    {
        yield 'ticket queue' => ['/tickets', TicketQueueQuery::KEY];

        yield 'agent roster' => ['/agents', AgentRosterQuery::KEY];
    }

    #[Test]
    #[DataProvider('clientTables')]
    public function aClientSideTableReadsNoStateFromTheQuery(string $path, string $key): void
    {
        $response = $this->handle('GET', $path . '?' . $key . '=x', [], ['HTTP_X_INERTIA' => 'true']);

        self::assertSame(200, $response->getStatusCode());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function clientTables(): iterable
    {
        yield 'dashboard open tickets' => ['/', 'open_tickets'];

        yield 'parity' => ['/parity', 'parity'];
    }
}
