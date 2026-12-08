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

use CURLFile;
use Middag\Demo\Helpdesk\Shell\WordPress\Kernel;
use PHPUnit\Framework\Assert;

/**
 * A browser of the site under test over real HTTP (WORDPRESS_URL), for the
 * tests of the WordPress shell that need the cookie and nonce semantics of a
 * real request: one cookie jar, a sign-in through wp-login.php with the E2E
 * users (DEMO_USER_PASSWORD), and the page props of the plugin's admin page.
 */
final readonly class SiteBrowser
{
    private string $cookies;

    private function __construct(private string $url)
    {
        $this->cookies = (string) tempnam(sys_get_temp_dir(), 'helpdesk-cookies-');
    }

    public function __destruct()
    {
        if (is_file($this->cookies)) {
            unlink($this->cookies);
        }
    }

    /**
     * A browser for the served site, or null when the site is not served.
     */
    public static function open(): ?self
    {
        $url = getenv('WORDPRESS_URL');
        $password = getenv('DEMO_USER_PASSWORD');

        return \is_string($url) && $url !== '' && \is_string($password) && $password !== '' ? new self(rtrim($url, '/')) : null;
    }

    public function signIn(string $email): void
    {
        $this->request('GET', '/wp-login.php');
        $login = $this->request('POST', '/wp-login.php', ['log' => $email, 'pwd' => (string) getenv('DEMO_USER_PASSWORD'), 'testcookie' => '1']);
        Assert::assertSame(302, $login['status'], $email . ' signs in');
    }

    /**
     * The props of the plugin's admin page, as the first visit hands them to the ui.
     *
     * @return array<string, mixed>
     */
    public function pageProps(): array
    {
        $html = $this->request('GET', '/wp-admin/admin.php?page=' . Kernel::COMPONENT . '&route=%2F')['body'];
        Assert::assertSame(1, preg_match('/<script type="application\/json" data-page="[^"]+">(.*?)<\/script>/s', $html, $match), 'the admin page carries the page object');
        $page = json_decode(str_replace('<\/', '</', $match[1]), true);
        Assert::assertIsArray($page);
        Assert::assertIsArray($page['props'] ?? null);

        return $page['props'];
    }

    /**
     * The nonce of the plugin's page action (middag-helpdesk:middag), the page's csrfToken prop.
     */
    public function pageNonce(): string
    {
        $token = $this->pageProps()['csrfToken'] ?? null;
        Assert::assertIsString($token);

        return $token;
    }

    /**
     * A multipart POST of one file under the field `file`, with the form fields.
     *
     * @param array<string, string> $form
     * @param list<string>          $headers
     *
     * @return array{status: int, body: string, location: string}
     */
    public function upload(string $path, string $name, string $contents, array $form = [], array $headers = []): array
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'helpdesk-upload-');
        file_put_contents($file, $contents);

        try {
            return $this->request('POST', $path, [...$form, 'file' => new CURLFile($file, 'text/plain', $name)], $headers);
        } finally {
            unlink($file);
        }
    }

    /**
     * @param array<string, CURLFile|string> $form
     * @param list<string>                   $headers
     *
     * @return array{status: int, body: string, location: string}
     */
    public function request(string $method, string $path, array $form = [], array $headers = []): array
    {
        $curl = curl_init(str_starts_with($path, 'http') ? $path : $this->url . $path);
        Assert::assertNotFalse($curl);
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
            $multipart = array_filter($form, static fn (CURLFile|string $value): bool => $value instanceof CURLFile) !== [];
            curl_setopt($curl, CURLOPT_POSTFIELDS, $multipart ? $form : http_build_query($form));
        }

        $body = curl_exec($curl);
        $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $location = curl_getinfo($curl, CURLINFO_REDIRECT_URL);
        curl_close($curl);

        return ['status' => (int) $status, 'body' => \is_string($body) ? $body : '', 'location' => \is_string($location) ? $location : ''];
    }

    /**
     * @param array{status: int, body: string, location: string} $response
     *
     * @return array<mixed>
     */
    public static function json(array $response): array
    {
        $decoded = json_decode($response['body'], true);

        return \is_array($decoded) ? $decoded : [];
    }
}
