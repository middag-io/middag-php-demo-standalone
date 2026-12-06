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

use Middag\Demo\Helpdesk\Http\AgentController;
use Middag\Demo\Helpdesk\Http\Middleware\ApiRequestIdMiddleware;
use Middag\Demo\Helpdesk\Security\AccessCapability;
use Middag\Demo\Helpdesk\Security\SuperviseCapability;
use Middag\Demo\Helpdesk\Shell\Standalone\Http\ErrorPageRenderer;
use Middag\Demo\Helpdesk\Shell\Standalone\Seed\UserSeeder;
use Middag\Demo\Helpdesk\Tests\Support\DemoTestCase;
use Middag\Framework\Http\Attribute\Auth;
use Middag\Framework\Http\Auth\SessionAuthenticator;
use Middag\Framework\Http\Contract\ExceptionRendererInterface;
use Middag\Framework\Http\DefaultExceptionRenderer;
use Middag\Framework\Http\FatalErrorHandler;
use Middag\Framework\Http\Security\SessionCsrfTokenStorage;
use Middag\Framework\Shared\ValueObject\Uuid;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;
use ReflectionMethod;
use RuntimeException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

/**
 * The framework HTTP seams the demo wires: CORS and route middleware declared by
 * attribute, the rich capability requirement, public routes, error pages with
 * error reporting, the fatal-error envelope and the in-memory session.
 *
 * @internal
 */
#[CoversNothing]
final class HttpSeamsTest extends DemoTestCase
{
    #[Test]
    public function corsAnswersOnlyTheAllowedOrigin(): void
    {
        $allowed = $this->handle('GET', '/api/entities/customers', [], ['HTTP_ORIGIN' => 'http://localhost:5173', 'HTTP_ACCEPT' => 'application/json']);
        self::assertSame('http://localhost:5173', $allowed->headers->get('Access-Control-Allow-Origin'));

        $other = $this->handle('GET', '/api/entities/customers', [], ['HTTP_ORIGIN' => 'https://elsewhere.example', 'HTTP_ACCEPT' => 'application/json']);
        self::assertNull($other->headers->get('Access-Control-Allow-Origin'));
    }

    #[Test]
    public function apiRouteMiddlewareStampsATimeOrderedRequestId(): void
    {
        $response = $this->handle('GET', '/api/entities/agents', [], ['HTTP_ACCEPT' => 'application/json']);

        $requestId = (string) $response->headers->get(ApiRequestIdMiddleware::HEADER);
        self::assertSame(7, Uuid::fromString($requestId)->version());

        // Page routes do not declare the middleware.
        self::assertNull($this->handle('GET', '/tickets')->headers->get(ApiRequestIdMiddleware::HEADER));
    }

    #[Test]
    public function createdTicketCarriesItsVisualReference(): void
    {
        $response = $this->handle('POST', '/api/tickets', ['subject' => 'Printer offline', 'customer_id' => 1, 'priority' => 'normal', 'channel' => 'web'], ['HTTP_ACCEPT' => 'application/json']);

        self::assertSame(201, $response->getStatusCode());
        $payload = $this->json($response);
        self::assertIsString($payload['ref'] ?? null);
        self::assertSame(12, \strlen((string) $payload['ref']));
    }

    #[Test]
    public function theAgentRoutesNameDomainCapabilities(): void
    {
        $class = (new ReflectionClass(AgentController::class))->getAttributes(Auth::class)[0]->newInstance();
        $panel = (new ReflectionMethod(AgentController::class, 'panel'))->getAttributes(Auth::class)[0]->newInstance();

        self::assertSame([AccessCapability::KEY], $class->capabilities);
        self::assertSame([SuperviseCapability::KEY], $panel->capabilities);
        self::assertSame(SuperviseCapability::KEY, (new SuperviseCapability())->capabilityReference()->key);
    }

    #[Test]
    public function loginAndHelpArePublicRoutes(): void
    {
        $this->handle('POST', '/logout');

        self::assertSame(200, $this->handle('GET', '/help')->getStatusCode());
        self::assertSame(200, $this->handle('GET', '/login')->getStatusCode());
        self::assertSame(303, $this->handle('GET', '/tickets')->getStatusCode(), 'a guarded page still redirects to the login');
    }

    #[Test]
    public function unknownRouteRendersTheNotFoundPage(): void
    {
        self::assertInstanceOf(ErrorPageRenderer::class, $this->service(ExceptionRendererInterface::class));
        self::assertInstanceOf(DefaultExceptionRenderer::class, $this->service(ExceptionRendererInterface::class));

        $response = $this->handle('GET', '/no-such-page');

        self::assertSame(404, $response->getStatusCode());
        self::assertStringContainsString('text/html', (string) $response->headers->get('Content-Type'));
        self::assertStringContainsString('data-testid="error-page-title"', (string) $response->getContent());
    }

    #[Test]
    public function faultRoutesAnswer404OutsideFaultMode(): void
    {
        $this->signIn(UserSeeder::SUPERVISOR_EMAIL);

        self::assertSame(404, $this->handle('GET', '/_test/crash')->getStatusCode());
        self::assertSame(404, $this->handle('GET', '/_test/outbox')->getStatusCode());
    }

    #[Test]
    public function aServerErrorCarriesNoDetailOutsideDebug(): void
    {
        $renderer = new ErrorPageRenderer(false);
        $request = Request::create('/api/tickets', 'POST');

        $server = $renderer->render(new RuntimeException('secret detail'), $request, 500, 'server_error', 'secret detail', true);

        self::assertSame(500, $server->getStatusCode());
        self::assertStringNotContainsString('secret detail', (string) $server->getContent());
    }

    #[Test]
    public function fatalErrorHandlerAnswersWithThe500Envelope(): void
    {
        $error = ['type' => E_ERROR, 'message' => 'Allowed memory size exhausted', 'file' => __FILE__, 'line' => __LINE__];

        [$status, $contentType, $body] = (new FatalErrorHandler())->buildResponse($error, 'fatal_error', true);

        self::assertSame(500, $status);
        self::assertStringContainsString('application/json', $contentType);
        self::assertStringContainsString('fatal_error', $body);
        self::assertStringNotContainsString('Allowed memory', $body, 'the message stays out of a production response');
    }

    #[Test]
    public function theSessionAuthenticatorMigratesTheSessionAtLogin(): void
    {
        $session = new Session(new MockArraySessionStorage());
        $authenticator = new SessionAuthenticator($session, new SessionCsrfTokenStorage($session));
        $session->start();
        $before = $session->getId();

        $authenticator->login(7, ['name' => 'Ana']);

        self::assertTrue($authenticator->check());
        self::assertSame(7, $authenticator->id());
        self::assertNotSame($before, $session->getId(), 'the login migrates the session id');
        $authenticator->logout();
        self::assertFalse($authenticator->check());
    }
}
