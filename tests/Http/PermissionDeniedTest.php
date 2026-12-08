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

use Middag\Demo\Helpdesk\Entity\Agent;
use Middag\Demo\Helpdesk\Persistence\Repository\AgentRepository;
use Middag\Demo\Helpdesk\Tests\Support\DemoTestCase;
use Middag\Framework\Database\Contract\ConnectionAdapterInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;

/**
 * A refused capability writes nothing: the agent (access, no supervise) posts
 * the supervisor-only agent panel, gets the 403 envelope, and the record keeps
 * its values.
 *
 * @internal
 */
#[CoversNothing]
final class PermissionDeniedTest extends DemoTestCase
{
    #[Test]
    public function aDeniedPostLeavesTheRecordUnchanged(): void
    {
        $before = $this->agent();

        $response = $this->handle('POST', '/agents/' . $before->getId() . '/panel', [
            'name' => 'Denied rename',
            'role' => 'supervisor',
            'active' => '0',
        ], ['HTTP_ACCEPT' => 'application/json']);

        self::assertSame(403, $response->getStatusCode());
        self::assertSame('forbidden', $this->json($response)['error']);
        self::assertEquals($before->toArray(), $this->agent()->toArray());
    }

    #[Test]
    public function theParityPageNeedsTheSuperviseCapability(): void
    {
        // The signed-in agent holds helpdesk:access, not helpdesk:supervise.
        $response = $this->handle('GET', '/parity', [], ['HTTP_ACCEPT' => 'application/json']);

        self::assertSame(403, $response->getStatusCode());
        self::assertSame('forbidden', $this->json($response)['error']);
    }

    protected function seedsHelpdesk(): bool
    {
        return true;
    }

    private function agent(): Agent
    {
        $agent = (new AgentRepository($this->service(ConnectionAdapterInterface::class)))->find(1);
        self::assertInstanceOf(Agent::class, $agent);

        return $agent;
    }
}
