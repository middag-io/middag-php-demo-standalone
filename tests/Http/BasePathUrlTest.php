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

use Middag\Demo\Helpdesk\Persistence\Repository\AttachmentRepository;
use Middag\Demo\Helpdesk\Tests\Support\DemoTestCase;
use Middag\Framework\Filesystem\Contract\FilesystemInterface;
use Middag\Framework\Http\Contract\AuthenticatorInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Every URL the domain emits comes from the router: served under a sub-path
 * (a front controller at /app/index.php, as a Moodle plugin or an app in a
 * sub-directory is), the redirects, action links, form actions, table row
 * templates, autocomplete endpoints and attachment URLs carry that prefix;
 * served at the root, they are the same strings as before.
 *
 * @internal
 */
#[CoversNothing]
final class BasePathUrlTest extends DemoTestCase
{
    /** The keys of the page props whose string values are URLs. */
    private const array URL_KEYS = ['href', 'url', 'action', 'endpoint', 'rowHref', 'autocompleteHref', 'cancelHref', 'redirect', 'logoutUrl'];

    /** The base URL of the request: '' at the root, the front controller under a sub-path. */
    private string $base = '';

    /** @var list<string> */
    private array $written = [];

    protected function tearDown(): void
    {
        $files = $this->service(FilesystemInterface::class);
        foreach ($this->written as $path) {
            if ($files->exists($path)) {
                $files->delete($path);
            }
        }
        parent::tearDown();
    }

    #[Test]
    #[DataProvider('bases')]
    public function postRedirectsCarryTheBasePath(string $base): void
    {
        $this->base = $base;
        $id = $this->createTicket();

        $comment = $this->request('POST', '/tickets/' . $id . '/comments', ['body' => 'A comment']);
        self::assertSame(303, $comment->getStatusCode());
        self::assertSame($base . '/tickets/' . $id, $comment->headers->get('Location'));

        $wizard = $this->request('POST', '/tickets/new', ['subject' => 'Wizard', 'customer_id' => '1', 'priority' => 'normal', 'channel' => 'web']);
        self::assertSame(303, $wizard->getStatusCode());
        self::assertSame($base . '/tickets/new?step=2', $wizard->headers->get('Location'));

        $this->session()->remove('ticket_wizard');
        $restart = $this->request('POST', '/tickets/new/confirm');
        self::assertSame($base . '/tickets/new?step=1', $restart->headers->get('Location'));

        $closeJson = $this->request('POST', '/tickets/' . $id . '/close', [], ['HTTP_ACCEPT' => 'application/json']);
        self::assertSame($base . '/tickets/' . $id, $this->json($closeJson)['redirect'] ?? null);

        $id = $this->createTicket();
        $close = $this->request('POST', '/tickets/' . $id . '/close');
        self::assertSame(303, $close->getStatusCode());
        self::assertSame($base . '/tickets/' . $id, $close->headers->get('Location'));
    }

    #[Test]
    #[DataProvider('bases')]
    public function theTicketPageLinksCarryTheBasePath(string $base): void
    {
        $this->base = $base;
        $id = $this->createTicket();

        $props = $this->props('/tickets/' . $id);
        $contract = $props['contract'];
        $actions = array_column($contract['page']['actions'] ?? [], 'target', 'id');

        self::assertSame(['kind' => 'link', 'href' => $base . '/tickets/' . $id . '/edit'], $this->linkTarget($actions['edit'] ?? []));
        self::assertSame(['kind' => 'link', 'href' => $base . '/tickets/' . $id . '/attachments'], $this->linkTarget($actions['attachments'] ?? []));
        self::assertSame(['kind' => 'link', 'href' => $base . '/tickets'], $this->linkTarget($actions['back'] ?? []));
        self::assertSame($base . '/tickets/' . $id . '/close', $actions['close']['endpoint'] ?? null);
        self::assertSame($base . '/tickets', $contract['page']['breadcrumbs'][0]['href'] ?? null);
        self::assertContains($base . '/tickets/' . $id . '/comments', $this->urls($contract), 'the comment form posts under the base path');
        self::assertSame($base . '/logout', $props['auth']['logoutUrl'] ?? null);

        $this->assertEveryUrlCarriesTheBase($props);
    }

    #[Test]
    #[DataProvider('bases')]
    public function theTicketFormAutocompleteHrefsCarryTheBasePath(string $base): void
    {
        $this->base = $base;
        $id = $this->createTicket();

        foreach (['/tickets/new', '/tickets/' . $id . '/edit'] as $path) {
            $props = $this->props($path);
            $hrefs = [];
            foreach ($props['contract']['layout']['regions']['content'] ?? [] as $block) {
                foreach (self::fieldNodes($block['data']['schema'] ?? []) as $field) {
                    if (isset($field['props']['autocompleteHref'])) {
                        $hrefs[$field['key']] = $field['props']['autocompleteHref'];
                    }
                }
            }

            self::assertSame(['customer_id' => $base . '/api/entities/customers', 'agent_id' => $base . '/api/entities/agents'], $hrefs, $path);
            $this->assertEveryUrlCarriesTheBase($props);
        }
    }

    #[Test]
    #[DataProvider('bases')]
    public function tableRowTemplatesCarryTheBasePathAndKeepThePlaceholder(string $base): void
    {
        $this->base = $base;
        $this->service(AuthenticatorInterface::class)->login(1, [
            'name' => 'Test User',
            'email' => 'test@demo.local',
            'capabilities' => ['helpdesk:access', 'helpdesk:supervise'],
        ]);

        $agents = $this->props('/agents');
        self::assertSame($base . '/agents/{id}', $agents['contract']['layout']['regions']['content'][0]['data']['rowHref'] ?? null);
        self::assertSame($base . '/agents/{id}/panel', $agents['editablePanel']['endpoint'] ?? null);
        $this->assertEveryUrlCarriesTheBase($agents);

        $tickets = $this->props('/tickets');
        self::assertContains($base . '/tickets/{id}', $this->urls($tickets['contract']));
        self::assertContains($base . '/tickets/new', $this->urls($tickets['contract']));
        $this->assertEveryUrlCarriesTheBase($tickets);

        $dashboard = $this->props('/');
        self::assertContains($base . '/tickets/{id}', $this->urls($dashboard['contract']));
        $this->assertEveryUrlCarriesTheBase($dashboard);

        foreach (['/customers', '/help'] as $path) {
            $props = $this->props($path);
            self::assertContains($base . '/tickets/new', $this->urls($props['contract']), $path);
            $this->assertEveryUrlCarriesTheBase($props);
        }
    }

    #[Test]
    #[DataProvider('bases')]
    public function attachmentUrlsCarryTheBasePath(string $base): void
    {
        $this->base = $base;
        $id = $this->createTicket();

        $path = tempnam(sys_get_temp_dir(), 'att');
        \assert(\is_string($path));
        file_put_contents($path, "one\ntwo\n");
        $upload = $this->request('POST', '/tickets/' . $id . '/attachments/upload', [], [], ['file' => new UploadedFile($path, 'notes.txt', 'text/plain', null, true)]);

        self::assertSame(303, $upload->getStatusCode());
        $location = (string) $upload->headers->get('Location');
        self::assertStringStartsWith($base . '/tickets/' . $id . '/attachments?token=', $location);
        $token = substr($location, (int) strpos($location, '=') + 1);

        $pending = $this->service(AttachmentRepository::class)->findPending($id, 2, $token);
        self::assertNotNull($pending);
        $this->written[] = $pending->path();
        $download = $base . '/tickets/' . $id . '/attachments/' . $pending->getId();

        $props = $this->props('/tickets/' . $id . '/attachments?token=' . $token);
        $form = $props['contract']['layout']['regions']['content'][0]['data'] ?? [];
        self::assertSame($base . '/tickets/' . $id . '/attachments', $form['action'] ?? null);
        self::assertSame($download, $form['values']['file']['url'] ?? null);
        $this->assertEveryUrlCarriesTheBase($props);

        $attach = $this->request('POST', '/tickets/' . $id . '/attachments', ['file' => $form['values']['file']]);
        self::assertSame($base . '/tickets/' . $id . '/attachments', $attach->headers->get('Location'));

        $props = $this->props('/tickets/' . $id . '/attachments');
        self::assertSame($base . '/tickets/' . $id . '/attachments/upload', $props['contract']['layout']['regions']['content'][0]['data']['action'] ?? null);
        self::assertContains($download, $this->urls($props['contract']), 'the attached file links to its download under the base path');
        self::assertSame(200, $this->request('GET', substr($download, \strlen($base)))->getStatusCode());
    }

    /** @return iterable<string, array{string}> */
    public static function bases(): iterable
    {
        yield 'served at the root' => [''];

        yield 'served under a sub-path' => ['/app/index.php'];
    }

    #[Test]
    #[DataProvider('servedPaths')]
    public function theErrorPageLinksBackToTheDashboardUnderTheBaseUrl(string $prefix, string $scriptName, string $baseUrl): void
    {
        $response = $this->firstVisit($prefix, $scriptName, '/no-such-page');

        self::assertSame(404, $response->getStatusCode());
        self::assertStringContainsString('<a href="' . $baseUrl . '/">Back to the dashboard</a>', (string) $response->getContent());
    }

    #[Test]
    #[DataProvider('servedPaths')]
    public function theFirstVisitLoadsTheAssetsUnderTheBasePath(string $prefix, string $scriptName, string $baseUrl, string $basePath): void
    {
        $response = $this->firstVisit($prefix, $scriptName, '/help');
        $html = (string) $response->getContent();

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('<link rel="stylesheet" href="' . $basePath . '/build/style.css">', $html);
        self::assertStringContainsString('<script type="module" src="' . $basePath . '/build/app.js"></script>', $html);
    }

    /**
     * The URL prefix of a request, its front controller, and the base URL and
     * base path Symfony derives from them.
     *
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function servedPaths(): iterable
    {
        yield 'served at the root' => ['', '/index.php', '', ''];

        yield 'served through the front controller of a sub-path' => ['/app/index.php', '/app/index.php', '/app/index.php', '/app'];

        yield 'served under a rewritten sub-path' => ['/app', '/app/index.php', '/app', '/app'];
    }

    /**
     * Send a request to `$path` of the app, under the base path of the test.
     *
     * @param array<string, mixed> $params
     * @param array<string, mixed> $server
     * @param array<string, mixed> $files
     */
    private function request(string $method, string $path, array $params = [], array $server = [], array $files = []): Response
    {
        if (\in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            $server['HTTP_X_CSRF_TOKEN'] = $this->csrfToken();
        }
        if ($this->base !== '') {
            $server += [
                'SCRIPT_NAME' => $this->base,
                'SCRIPT_FILENAME' => '/var/www/html' . $this->base,
                'PHP_SELF' => $this->base . parse_url($path, PHP_URL_PATH),
            ];
        }

        return $this->send(Request::create('http://localhost' . $this->base . $path, $method, $params, [], $files, $server));
    }

    /**
     * A first (non-Inertia) browser visit to `$path`, served under `$prefix`
     * by the front controller `$scriptName`.
     */
    private function firstVisit(string $prefix, string $scriptName, string $path): Response
    {
        return $this->send(Request::create('http://localhost' . $prefix . $path, 'GET', [], [], [], [
            'SCRIPT_NAME' => $scriptName,
            'SCRIPT_FILENAME' => '/var/www/html' . $scriptName,
            'PHP_SELF' => $scriptName,
            'HTTP_ACCEPT' => 'text/html',
        ]));
    }

    /**
     * The Inertia props of a page, read with an Inertia visit.
     *
     * @return array<string, mixed>
     */
    private function props(string $path): array
    {
        $response = $this->request('GET', $path, [], ['HTTP_X_INERTIA' => 'true']);
        self::assertSame(200, $response->getStatusCode(), $path);

        return (array) $this->json($response)['props'];
    }

    private function createTicket(): int
    {
        $response = $this->request('POST', '/api/tickets', ['subject' => 'Base path ticket', 'customer_id' => '1', 'priority' => 'normal', 'channel' => 'web'], ['HTTP_ACCEPT' => 'application/json']);

        return (int) $this->json($response)['id'];
    }

    /**
     * @param array<string, mixed> $target
     *
     * @return array<string, mixed>
     */
    private function linkTarget(array $target): array
    {
        return array_intersect_key($target, ['kind' => true, 'href' => true]);
    }

    /**
     * Every local URL under a URL key of the props, in document order.
     *
     * @param array<mixed> $data
     *
     * @return list<string>
     */
    private function urls(array $data): array
    {
        $urls = [];
        array_walk_recursive($data, static function (mixed $value, int|string $key) use (&$urls): void {
            if (\in_array($key, self::URL_KEYS, true) && \is_string($value) && str_starts_with($value, '/')) {
                $urls[] = $value;
            }
        });

        return $urls;
    }

    /**
     * Under a sub-path, no local URL of the page points outside it.
     *
     * @param array<mixed> $props
     */
    private function assertEveryUrlCarriesTheBase(array $props): void
    {
        if ($this->base === '') {
            return;
        }
        foreach ($this->urls($props) as $url) {
            self::assertStringStartsWith($this->base . '/', $url, 'a URL of the page points outside the base path');
        }
    }
}
