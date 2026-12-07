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
 * The nonce of the plugin's page action is bound to the user and to the login
 * session it was issued for, over real HTTP: on an admin POST, a nonce issued
 * to another user, or to a session that logged out, gets 403
 * csrf_token_mismatch, and the nonce of the current session passes. The
 * logout is the one the page hands the ui (the auth prop's logoutUrl).
 *
 * @internal
 */
#[CoversNothing]
final class NonceBindingTest extends TestCase
{
    private const string ROUTE = '/wp-admin/admin.php?page=' . Kernel::COMPONENT . '&route=%2Fapi%2Ftickets';

    #[Test]
    public function aNonceIssuedToAnotherUserIsRefused(): void
    {
        $supervisor = $this->browser();
        $supervisor->signIn('demo@example.com');

        $agent = $this->browser();
        $agent->signIn('agent@example.com');

        $refused = $agent->request('POST', self::ROUTE, $this->ticket(), ['Accept: application/json', 'X-CSRF-Token: ' . $supervisor->pageNonce()]);
        self::assertSame(403, $refused['status'], $refused['body']);
        self::assertSame('csrf_token_mismatch', SiteBrowser::json($refused)['error'] ?? null);

        $granted = $agent->request('POST', self::ROUTE, $this->ticket(), ['Accept: application/json', 'X-CSRF-Token: ' . $agent->pageNonce()]);
        self::assertSame(201, $granted['status'], $granted['body']);
    }

    #[Test]
    public function aNonceOfASessionThatLoggedOutIsRefused(): void
    {
        $browser = $this->browser();
        $browser->signIn('demo@example.com');

        $props = $browser->pageProps();
        $stale = $props['csrfToken'] ?? null;
        $logoutUrl = $props['auth']['logoutUrl'] ?? null;
        self::assertIsString($stale);
        self::assertIsString($logoutUrl);

        $logout = $browser->request('GET', $logoutUrl);
        self::assertSame(302, $logout['status'], 'the logout URL of the page signs out without a confirmation page');
        self::assertStringContainsString('loggedout=true', $logout['location']);

        $browser->signIn('demo@example.com');
        $refused = $browser->request('POST', self::ROUTE, $this->ticket(), ['Accept: application/json', 'X-CSRF-Token: ' . $stale]);
        self::assertSame(403, $refused['status'], $refused['body']);
        self::assertSame('csrf_token_mismatch', SiteBrowser::json($refused)['error'] ?? null);
    }

    private function browser(): SiteBrowser
    {
        $browser = SiteBrowser::open();

        if (!$browser instanceof SiteBrowser) {
            self::markTestSkipped('Serve the site at WORDPRESS_URL and set DEMO_USER_PASSWORD.');
        }

        return $browser;
    }

    /**
     * @return array<string, string>
     */
    private function ticket(): array
    {
        return ['subject' => 'Nonce binding ' . bin2hex(random_bytes(4)), 'customer_id' => '1', 'priority' => 'normal', 'channel' => 'web'];
    }
}
