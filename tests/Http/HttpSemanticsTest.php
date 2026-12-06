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

use Middag\Demo\Helpdesk\Tests\Support\DemoTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpFoundation\Request;

/**
 * The HTTP semantics the framework kernel gives the demo routes: 405 with
 * Allow, HEAD on a GET route, OPTIONS without #[Cors], the trailing slash,
 * 400 on a request the kernel cannot read, and problem+json by Accept.
 *
 * @internal
 */
#[CoversNothing]
final class HttpSemanticsTest extends DemoTestCase
{
    private const array JSON = ['HTTP_ACCEPT' => 'application/json'];

    #[Test]
    public function aKnownPathWithAnotherMethodIs405WithAllow(): void
    {
        $response = $this->handle('DELETE', '/tickets', [], self::JSON);

        self::assertSame(405, $response->getStatusCode());
        self::assertSame('GET, POST', $response->headers->get('Allow'));
        self::assertSame('method_not_allowed', $this->json($response)['error']);

        $postOnly = $this->handle('GET', '/api/tickets', [], self::JSON);
        self::assertSame(405, $postOnly->getStatusCode());
        self::assertSame('POST', $postOnly->headers->get('Allow'));
    }

    #[Test]
    public function headIsServedByTheGetRouteWithoutABody(): void
    {
        $get = $this->handle('GET', '/help');
        $head = $this->handle('HEAD', '/help');

        self::assertSame(200, $head->getStatusCode());
        self::assertSame($get->headers->get('Content-Type'), $head->headers->get('Content-Type'));
        self::assertSame('', (string) $head->getContent());
        self::assertNotSame('', (string) $get->getContent());
    }

    #[Test]
    public function optionsIsNotAnsweredWithoutCors(): void
    {
        // No demo action carries #[Cors] (DEMO-002 forbids it in domain/), so a
        // preflight is matched like any other method: 405 with Allow, never a 204.
        $preflight = $this->handle('OPTIONS', '/api/entities/customers', [], self::JSON + [
            'HTTP_ORIGIN' => 'http://localhost:5173',
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'GET',
        ]);

        self::assertSame(405, $preflight->getStatusCode());
        self::assertSame('GET', $preflight->headers->get('Allow'));
        self::assertNull($preflight->headers->get('Access-Control-Allow-Methods'));
        self::assertSame('method_not_allowed', $this->json($preflight)['error']);

        $plain = $this->handle('OPTIONS', '/help', [], self::JSON);
        self::assertSame(405, $plain->getStatusCode());
        self::assertSame('GET', $plain->headers->get('Allow'));
        self::assertSame('method_not_allowed', $this->json($plain)['error']);
    }

    #[Test]
    public function aGetWithATrailingSlashRedirectsPermanentlyKeepingTheQuery(): void
    {
        $response = $this->handle('GET', '/tickets/?page=2');

        self::assertSame(301, $response->getStatusCode());
        self::assertSame('http://localhost/tickets?page=2', $response->headers->get('Location'));
    }

    #[Test]
    public function anUnsafeRequestWithATrailingSlashIsNotFound(): void
    {
        $response = $this->handle('POST', '/tickets/', [], self::JSON);

        self::assertSame(404, $response->getStatusCode());
        self::assertSame('not_found', $this->json($response)['error']);
    }

    #[Test]
    public function aMalformedJsonBodyIs400(): void
    {
        $response = $this->app->handle($this->malformedJsonPost('application/json'));

        self::assertSame(400, $response->getStatusCode());
        self::assertSame(['success' => false, 'error' => 'http_error', 'message' => 'Bad Request'], $this->json($response));
    }

    #[Test]
    public function anUntrustedHostIs400(): void
    {
        $response = $this->handle('GET', '/help', [], self::JSON + ['HTTP_HOST' => 'bad host!']);

        self::assertSame(400, $response->getStatusCode());
        self::assertSame(['success' => false, 'error' => 'http_error', 'message' => 'Bad Request'], $this->json($response));
    }

    #[Test]
    public function problemJsonIsChosenByAccept(): void
    {
        $id = '/tickets/999999';

        $envelope = $this->handle('GET', $id, [], self::JSON);
        self::assertStringContainsString('application/json', (string) $envelope->headers->get('Content-Type'));
        self::assertSame('not_found', $this->json($envelope)['error']);

        $problem = $this->handle('GET', $id, [], ['HTTP_ACCEPT' => 'application/problem+json']);
        self::assertSame(404, $problem->getStatusCode());
        self::assertSame('application/problem+json', $problem->headers->get('Content-Type'));
        $body = $this->json($problem);
        self::assertSame('urn:middag:error:not_found', $body['type']);
        self::assertSame('Not Found', $body['title']);
        self::assertSame(404, $body['status']);
        self::assertSame('not_found', $body['code']);
    }

    #[Test]
    public function problemJsonCarriesTheViolationsOfA422(): void
    {
        $response = $this->handle('POST', '/api/tickets', ['priority' => 'high'], ['HTTP_ACCEPT' => 'application/problem+json']);

        self::assertSame(422, $response->getStatusCode());
        self::assertSame('application/problem+json', $response->headers->get('Content-Type'));
        $body = $this->json($response);
        self::assertSame('validation_failed', $body['code']);
        self::assertContains('subject', array_column($body['violations'], 'propertyPath'));
    }

    #[Test]
    public function problemJsonAnswersA400Too(): void
    {
        $response = $this->app->handle($this->malformedJsonPost('application/problem+json'));

        self::assertSame(400, $response->getStatusCode());
        self::assertSame('application/problem+json', $response->headers->get('Content-Type'));
        self::assertSame('http_error', $this->json($response)['code']);
    }

    private function malformedJsonPost(string $accept): Request
    {
        return Request::create('/api/tickets', 'POST', [], [], [], [
            'HTTP_ACCEPT' => $accept,
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_CSRF_TOKEN' => $this->csrfToken(),
        ], '{not json');
    }
}
