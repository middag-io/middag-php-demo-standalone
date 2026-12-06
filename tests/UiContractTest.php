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

namespace Middag\Demo\Helpdesk\Tests;

use Middag\Demo\Helpdesk\Tests\Support\DemoTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;

/**
 * Asserts the demo emits the ui 0.5.0 contract on the wire: a full PageContract
 * envelope and a partial Fragment envelope, each self-describing for the client.
 *
 * @internal
 */
#[CoversNothing]
final class UiContractTest extends DemoTestCase
{
    #[Test]
    public function pageEndpointEmitsFullPageContract(): void
    {
        $payload = $this->json($this->handle('GET', '/ui/page'));

        self::assertSame('2', $payload['version']);
        self::assertSame('basic', $payload['shell']);
        self::assertSame('Ticket dashboard', $payload['page']['title']);
        self::assertArrayHasKey('content', $payload['layout']['regions']);

        $types = array_map(static fn (array $b): string => $b['type'], $payload['layout']['regions']['content']);
        self::assertContains('metric_card', $types);
        self::assertContains('dense_table', $types);

        self::assertCount(1, $payload['notifications']);
        self::assertSame('success', $payload['notifications'][0]['level']);
    }

    #[Test]
    public function fragmentEndpointEmitsPartialTableFragment(): void
    {
        $payload = $this->json($this->handle('GET', '/ui/fragment'));

        self::assertSame('2', $payload['version']);
        self::assertSame('table', $payload['kind']);
        self::assertCount(2, $payload['payload']['columns']);
        self::assertSame(25, $payload['payload']['options']['perPage']);
        self::assertSame('info', $payload['notifications'][0]['level']);
    }
}
