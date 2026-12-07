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

use Middag\Demo\Helpdesk\Shell\WordPress\Kernel;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The nonce of the REST mount over real HTTP (DEMO-002, "Security per
 * target"): a cookie REST write of the signed-in supervisor without the
 * `wp_rest` nonce is anonymous to WordPress core and gets the gate's login
 * answer; with the nonce of the plugin's page action (middag-helpdesk:middag)
 * it gets core's 403 rest_cookie_invalid_nonce; with `wp_rest` it reaches the
 * gate and the action. The site under test is served at WORDPRESS_URL, with
 * the E2E users (DEMO_USER_PASSWORD).
 *
 * @internal
 */
#[CoversNothing]
final class RestNonceTest extends TestCase
{
    private const string ROUTE = '/?rest_route=/' . Kernel::COMPONENT . '/v1/api/tickets';

    private SiteBrowser $browser;

    protected function setUp(): void
    {
        $browser = SiteBrowser::open();

        if (!$browser instanceof SiteBrowser) {
            self::markTestSkipped('Serve the site at WORDPRESS_URL and set DEMO_USER_PASSWORD.');
        }

        $this->browser = $browser;
        $this->browser->signIn('demo@example.com');
    }

    #[Test]
    public function aCookieWriteWithoutTheRestNonceIsAnonymous(): void
    {
        $response = $this->browser->request('POST', self::ROUTE, $this->ticket(), ['Accept: application/json']);

        self::assertSame(401, $response['status']);
        self::assertSame('unauthorized', SiteBrowser::json($response)['code'] ?? null);
    }

    #[Test]
    public function thePageActionNonceIsRefusedByCore(): void
    {
        $response = $this->browser->request('POST', self::ROUTE, $this->ticket(), ['Accept: application/json', 'X-WP-Nonce: ' . $this->browser->pageNonce()]);

        self::assertSame(403, $response['status']);
        self::assertSame('rest_cookie_invalid_nonce', SiteBrowser::json($response)['code'] ?? null);
    }

    #[Test]
    public function theRestNonceReachesTheGateAndTheAction(): void
    {
        $nonce = $this->browser->request('GET', '/wp-admin/admin-ajax.php?action=rest-nonce')['body'];
        $response = $this->browser->request('POST', self::ROUTE, $this->ticket(), ['Accept: application/json', 'X-WP-Nonce: ' . trim($nonce)]);

        self::assertSame(201, $response['status'], $response['body']);
        self::assertIsInt(SiteBrowser::json($response)['id'] ?? null);
    }

    /**
     * @return array<string, string>
     */
    private function ticket(): array
    {
        return ['subject' => 'REST nonce ' . bin2hex(random_bytes(4)), 'customer_id' => '1', 'priority' => 'normal', 'channel' => 'web'];
    }
}
