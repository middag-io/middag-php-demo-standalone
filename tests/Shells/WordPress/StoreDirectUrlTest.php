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
 * The direct URL of an upload in the WordPress protected store (DEMO-002,
 * point 9), behind real web servers: an upload through the plugin's admin
 * page lands in the store as attachments/<token>.bin, and a direct request
 * to its path under uploads answers 403 or 404 behind Apache, which reads the
 * store's .htaccess (AllowOverride All, as WordPress asks), and behind nginx,
 * which reads the rules of docs/wordpress-nginx.conf. The same servers serve
 * the site's PHP and a copy of the same file outside the store, with the
 * same owner and mode, so the refusal is the deny rule's, not a missing file
 * or a file the server cannot read.
 *
 * WORDPRESS_WEB_SERVERS lists the servers as name=base URL, comma separated
 * (the WordPress E2E jobs start them with
 * .github/scripts/wordpress-web-servers.sh); without it the test skips, and
 * those jobs refuse a skip.
 *
 * @internal
 */
#[CoversNothing]
final class StoreDirectUrlTest extends TestCase
{
    private const string TICKET = '2';

    /** @var list<string> the files this test wrote outside the store */
    private array $controls = [];

    protected function tearDown(): void
    {
        foreach ($this->controls as $control) {
            if (is_file($control)) {
                unlink($control);
            }
        }
    }

    #[Test]
    public function theStoredPathOfAnUploadIsRefusedBehindEachWebServer(): void
    {
        $servers = $this->servers();
        $browser = SiteBrowser::open();

        if ($servers === [] || !$browser instanceof SiteBrowser) {
            self::markTestSkipped('Set WORDPRESS_WEB_SERVERS (name=URL,...), serve the site at WORDPRESS_URL and set DEMO_USER_PASSWORD.');
        }

        self::assertArrayHasKey('apache', $servers);
        self::assertArrayHasKey('nginx', $servers);

        $browser->signIn('demo@example.com');
        $contents = 'Direct URL probe ' . bin2hex(random_bytes(8)) . "\n";
        $upload = $browser->upload(
            '/wp-admin/admin.php?page=' . Kernel::COMPONENT . '&route=' . rawurlencode('/tickets/' . self::TICKET . '/attachments/upload'),
            'probe.txt',
            $contents,
            [],
            ['X-CSRF-Token: ' . $browser->pageNonce()],
        );
        self::assertSame(303, $upload['status'], $upload['body']);
        self::assertSame(1, preg_match('/token=([0-9a-f]{32})/', $upload['location'], $match));

        $stored = glob($this->uploads() . '/middaglib-private/*/attachments/' . $match[1] . '.bin') ?: [];
        self::assertCount(1, $stored, 'the protected store holds the upload');
        self::assertSame($contents, file_get_contents($stored[0]));

        // The same bytes, owner and mode outside the store: the servers serve it.
        $control = $this->uploads() . '/direct-url-control-' . bin2hex(random_bytes(8)) . '.bin';
        $this->controls[] = $control;
        self::assertTrue(copy($stored[0], $control));
        self::assertTrue(chmod($control, fileperms($stored[0]) & 0o777));

        foreach ($servers as $name => $url) {
            $site = $this->get($url . '/wp-login.php');
            self::assertSame(200, $site['status'], $name . ' serves the site through PHP');
            self::assertStringContainsString('user_login', $site['body'], $name . ' serves the login page of the site');

            $served = $this->get($url . $this->path($control));
            self::assertSame(200, $served['status'], $name . ' serves a file of uploads outside the store');
            self::assertSame($contents, $served['body'], $name);

            $direct = $this->get($url . $this->path($stored[0]));
            self::assertContains($direct['status'], [403, 404], $name . ' refuses the stored path of the upload, got ' . $direct['status']);
            self::assertStringNotContainsString($contents, $direct['body'], $name . ' does not answer the bytes');
        }
    }

    /**
     * @return array<string, string> name => base URL
     */
    private function servers(): array
    {
        $servers = [];

        foreach (array_filter(explode(',', (string) getenv('WORDPRESS_WEB_SERVERS'))) as $entry) {
            [$name, $url] = array_map(trim(...), explode('=', $entry, 2)) + [1 => ''];

            if ($name !== '' && $url !== '') {
                $servers[$name] = rtrim($url, '/');
            }
        }

        return $servers;
    }

    private function uploads(): string
    {
        $uploads = wp_upload_dir(null, false);

        return (string) realpath((string) $uploads['basedir']);
    }

    /**
     * The URL path of a file of the site: its path under the WordPress root.
     */
    private function path(string $file): string
    {
        $root = (string) realpath(ABSPATH);
        $real = (string) realpath($file);
        self::assertStringStartsWith($root . '/', $real);

        return implode('/', array_map(rawurlencode(...), explode('/', substr($real, \strlen($root)))));
    }

    /**
     * @return array{status: int, body: string}
     */
    private function get(string $url): array
    {
        $curl = curl_init($url);
        self::assertNotFalse($curl);
        curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 30]);
        $body = curl_exec($curl);
        $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        curl_close($curl);

        return ['status' => (int) $status, 'body' => \is_string($body) ? $body : ''];
    }
}
