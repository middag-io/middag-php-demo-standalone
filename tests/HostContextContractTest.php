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

use Middag\Demo\Helpdesk\Shell\Standalone\Config\DemoComponentContext;
use Middag\Demo\Helpdesk\Shell\Standalone\Observability\DebugCollector;
use Middag\Demo\Helpdesk\Tests\Support\DemoTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The standalone component context: config/services.php binds
 * HostComponentContextInterface to DemoComponentContext, which the debug bar
 * consumes, and its asset version
 * is the Inertia version the composition sends.
 *
 * @internal
 */
#[CoversNothing]
final class HostContextContractTest extends DemoTestCase
{
    #[Test]
    public function theContainerBindsTheDemoComponentContext(): void
    {
        // The debug bar injects the bound context and prints its identity.
        $bar = $this->service(DebugCollector::class)->injectBar('<html><body></body></html>', Request::create('/help'), new Response());

        self::assertStringContainsString('<b>component:</b> demo-standalone ' . DemoComponentContext::VERSION, $bar);
        self::assertSame(self::projectRoot() . '/shells/standalone', (new DemoComponentContext())->basePath());
    }

    #[Test]
    public function theInertiaVersionIsTheComponentAssetVersion(): void
    {
        $page = $this->json($this->handle('GET', '/help', [], ['HTTP_X_INERTIA' => 'true']));

        // From middag-io/framework 2.0.0-rc.26 the Inertia version is
        // `{contract}.{build}`: the build part is the component's asset version.
        self::assertStringEndsWith(DemoComponentContext::VERSION, (string) $page['version']);
    }

    #[Test]
    public function aStaleClientVersionGetsAFullReload(): void
    {
        $response = $this->handle('GET', '/help', [], ['HTTP_X_INERTIA' => 'true', 'HTTP_X_INERTIA_VERSION' => 'stale']);

        self::assertSame(409, $response->getStatusCode());
        self::assertNotNull($response->headers->get('X-Inertia-Location'));
    }
}
