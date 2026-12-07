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

    private string $cookies = '';

    protected function setUp(): void
    {
        $password = getenv('DEMO_USER_PASSWORD');

        if (!\is_string(getenv('WORDPRESS_URL')) || !\is_string($password) || $password === '') {
            self::markTestSkipped('Serve the site at WORDPRESS_URL and set DEMO_USER_PASSWORD.');
        }

        $this->cookies = (string) tempnam(sys_get_temp_dir(), 'helpdesk-cookies-');
        $this->request('GET', '/wp-login.php');
        $login = $this->request('POST', '/wp-login.php', ['log' => 'demo@example.com', 'pwd' => $password, 'testcookie' => '1']);
        self::assertSame(302, $login['status'], 'the supervisor signs in');
    }

    protected function tearDown(): void
    {
        if ($this->cookies !== '' && is_file($this->cookies)) {
            unlink($this->cookies);
        }
    }

    #[Test]
    public function aCookieWriteWithoutTheRestNonceIsAnonymous(): void
    {
        $response = $this->request('POST', self::ROUTE, $this->ticket(), ['Accept: application/json']);

        self::assertSame(401, $response['status']);
        self::assertSame('unauthorized', $this->json($response)['code'] ?? null);
    }

    #[Test]
    public function thePageActionNonceIsRefusedByCore(): void
    {
        $response = $this->request('POST', self::ROUTE, $this->ticket(), ['Accept: application/json', 'X-WP-Nonce: ' . $this->pageNonce()]);

        self::assertSame(403, $response['status']);
        self::assertSame('rest_cookie_invalid_nonce', $this->json($response)['code'] ?? null);
    }

    #[Test]
    public function theRestNonceReachesTheGateAndTheAction(): void
    {
        $nonce = $this->request('GET', '/wp-admin/admin-ajax.php?action=rest-nonce')['body'];
        $response = $this->request('POST', self::ROUTE, $this->ticket(), ['Accept: application/json', 'X-WP-Nonce: ' . trim($nonce)]);

        self::assertSame(201, $response['status'], $response['body']);
        self::assertIsInt($this->json($response)['id'] ?? null);
    }

    /**
     * @return array<string, string>
     */
    private function ticket(): array
    {
        return ['subject' => 'REST nonce ' . bin2hex(random_bytes(4)), 'customer_id' => '1', 'priority' => 'normal', 'channel' => 'web'];
    }

    /**
     * The nonce of the plugin's page action, as the admin page hands it to the ui.
     */
    private function pageNonce(): string
    {
        $html = $this->request('GET', '/wp-admin/admin.php?page=' . Kernel::COMPONENT . '&route=%2F')['body'];
        self::assertSame(1, preg_match('/"csrfToken":"([^"]+)"/', $html, $match), 'the admin page carries the csrfToken prop');

        return $match[1];
    }

    /**
     * @param array{status: int, body: string} $response
     *
     * @return array<mixed>
     */
    private function json(array $response): array
    {
        $decoded = json_decode($response['body'], true);

        return \is_array($decoded) ? $decoded : [];
    }

    /**
     * @param array<string, string> $form
     * @param list<string>          $headers
     *
     * @return array{status: int, body: string}
     */
    private function request(string $method, string $path, array $form = [], array $headers = []): array
    {
        $curl = curl_init(rtrim((string) getenv('WORDPRESS_URL'), '/') . $path);
        self::assertNotFalse($curl);
        curl_setopt_array($curl, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_COOKIEJAR => $this->cookies,
            CURLOPT_COOKIEFILE => $this->cookies,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => 60,
        ]);

        if ($method === 'POST') {
            curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query($form));
        }

        $body = curl_exec($curl);
        $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        curl_close($curl);

        return ['status' => (int) $status, 'body' => \is_string($body) ? $body : ''];
    }
}
