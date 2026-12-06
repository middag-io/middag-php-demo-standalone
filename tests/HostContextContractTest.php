<?php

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
use Middag\Demo\Helpdesk\Tests\Support\DemoTestCase;
use Middag\Framework\Kernel\Contract\HostComponentContextInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;

/**
 * The standalone component context: config/services.php binds
 * HostComponentContextInterface to DemoComponentContext, and its asset version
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
        $context = $this->service(HostComponentContextInterface::class);

        self::assertInstanceOf(DemoComponentContext::class, $context);
        self::assertSame('demo-standalone', $context->componentName());
        self::assertSame(DemoComponentContext::VERSION, $context->assetVersion());
        self::assertSame(self::projectRoot() . '/shells/standalone', $context->basePath());
    }

    #[Test]
    public function theInertiaVersionIsTheComponentAssetVersion(): void
    {
        $page = $this->json($this->handle('GET', '/help', [], ['HTTP_X_INERTIA' => 'true']));

        self::assertSame(DemoComponentContext::VERSION, $page['version']);
    }

    #[Test]
    public function aStaleClientVersionGetsAFullReload(): void
    {
        $response = $this->handle('GET', '/help', [], ['HTTP_X_INERTIA' => 'true', 'HTTP_X_INERTIA_VERSION' => 'stale']);

        self::assertSame(409, $response->getStatusCode());
        self::assertNotNull($response->headers->get('X-Inertia-Location'));
    }
}
