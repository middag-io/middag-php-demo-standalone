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

use Middag\Demo\Helpdesk\Persistence\Model\Ticket;
use Middag\Demo\Helpdesk\Shell\Standalone\Seed\UserSeeder;
use Middag\Demo\Helpdesk\Tests\Support\Access\AccessProbeModule;
use Middag\Demo\Helpdesk\Tests\Support\Access\UndeclaredProbeController;
use Middag\Demo\Helpdesk\Tests\Support\DemoTestCase;
use Middag\Framework\Http\Contract\AuthenticatorInterface;
use Middag\Framework\Http\Contract\CapabilityCheckerInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * The framework security guarantees that the demo exercises through its own
 * composition, by their titles in the guarantee index of the framework's
 * API-STABILITY.md ("Security defaults"):
 *
 * - "A route without #[Auth] requires login when an authenticator is bound":
 *   aRouteWithoutAuthRequiresLogin.
 * - "A declaration whose port is missing fails the boot": the passing side
 *   only, everyDeclaredPortIsBoundAndARefusedCapabilityIs403 (every port is
 *   bound, so the demo boots and a refusal is a 403).
 * - "An unsafe request with a session needs a valid CSRF token":
 *   anUnsafeRequestWithoutAValidCsrfTokenIs403.
 * - "The session cookie is HttpOnly, SameSite=Lax and Secure over HTTPS" and
 *   "The XSRF-TOKEN cookie is Secure on a secure request": cookiesCarryTheirFlags.
 * - "Login regenerates the session id and the CSRF tokens" and "Logout
 *   invalidates the session": loginRotatesTheSessionAndTheTokenAndLogoutInvalidatesIt.
 * - "A response that used the session is Cache-Control private":
 *   aResponseThatUsedTheSessionIsPrivate.
 * - "A server error shows no detail outside debug":
 *   aServerErrorShowsNoDetailOutsideDebug.
 * - "Undeclared input fields never reach the validated data":
 *   anUndeclaredFieldNeverReachesTheTicket.
 *
 * Not exercised here, because the demo cannot reach them without breaking its
 * own composition or has no surface for them: the failing side of "A
 * declaration whose port is missing fails the boot"; "Access is decided before
 * the middleware, the resolver and the action" (an ordering inside the kernel);
 * the SQL guarantees ("SQL
 * values are bound, never interpolated", "SQL identifiers outside the grammar
 * are refused"); "The queue never unserializes a payload"; the logging
 * guarantees ("Logged errors are redacted and carry no argument values", "The
 * redacting logger redacts the context"); "A path outside the filesystem root
 * is refused"; "The HTTP client refuses private destinations"; and "A replayed
 * HMAC signature under a fresh timestamp fails" (the demo makes no outbound
 * call and verifies no signature). The framework suite covers each of them.
 *
 * The escaping guarantees ("The Inertia page object is escaped in the HTML
 * document", "The error page escapes the message") have a surface here: every
 * page is an Inertia document and errors render through the error page. The
 * escaping is the framework's own and the demo adds none, so the framework
 * suite proves it with hostile input; this class does not repeat it.
 *
 * @internal
 */
#[CoversNothing]
final class SecurityGuaranteesTest extends DemoTestCase
{
    private const array JSON = ['HTTP_ACCEPT' => 'application/json'];

    private const array TICKET = ['subject' => 'Guarantee probe', 'priority' => 'normal', 'channel' => 'web', 'customer_id' => 1];

    /** "A route without #[Auth] requires login when an authenticator is bound". */
    #[Test]
    public function aRouteWithoutAuthRequiresLogin(): void
    {
        self::assertSame(200, $this->handle('GET', UndeclaredProbeController::PATH, [], self::JSON)->getStatusCode());

        $this->signOut();
        $response = $this->handle('GET', UndeclaredProbeController::PATH, [], self::JSON);

        self::assertSame(401, $response->getStatusCode());
        self::assertSame('unauthorized', $this->json($response)['error']);
    }

    /**
     * "A declaration whose port is missing fails the boot", the side the demo
     * exercises: every declaration has its port,
     * so the composition boots and a capability refusal is a 403. The failing
     * side (a missing port fails the boot) is not exercised by the demo.
     */
    #[Test]
    public function everyDeclaredPortIsBoundAndARefusedCapabilityIs403(): void
    {
        self::assertInstanceOf(AuthenticatorInterface::class, $this->service(AuthenticatorInterface::class));
        self::assertInstanceOf(CapabilityCheckerInterface::class, $this->service(CapabilityCheckerInterface::class));

        $response = $this->handle('GET', '/agents/1/panel', [], self::JSON);

        self::assertSame(403, $response->getStatusCode());
        self::assertSame('forbidden', $this->json($response)['error']);
    }

    /** "An unsafe request with a session needs a valid CSRF token": a refusal is 403, never 419, and nothing is written. */
    #[Test]
    public function anUnsafeRequestWithoutAValidCsrfTokenIs403(): void
    {
        $missing = $this->handle('POST', '/api/tickets', self::TICKET, self::JSON, [], false);
        $wrong = $this->handle('POST', '/api/tickets', self::TICKET, self::JSON + ['HTTP_X_CSRF_TOKEN' => 'forged'], [], false);
        $overridden = $this->handle('POST', '/tickets', ['_method' => 'OPTIONS'] + self::TICKET, self::JSON, [], false);

        foreach ([$missing, $wrong, $overridden] as $response) {
            self::assertSame(403, $response->getStatusCode());
            self::assertSame('csrf_token_mismatch', $this->json($response)['error']);
        }

        self::assertSame(0, Ticket::query()->where('subject', self::TICKET['subject'])->count(), 'no refused request created a ticket');
    }

    /** "A server error shows no detail outside debug". */
    #[Test]
    public function aServerErrorShowsNoDetailOutsideDebug(): void
    {
        $_ENV['DEMO_FAULT_MODE'] = '1';

        try {
            $this->signIn(UserSeeder::SUPERVISOR_EMAIL);
            $response = $this->handle('GET', '/_test/crash', [], self::JSON);
        } finally {
            unset($_ENV['DEMO_FAULT_MODE']);
        }

        self::assertSame(500, $response->getStatusCode());
        $body = (string) $response->getContent();
        self::assertSame(['success' => false, 'error' => 'server_error', 'message' => 'Server Error'], $this->json($response));
        self::assertStringNotContainsString('crash route', $body);
        self::assertStringNotContainsString('RuntimeException', $body);
    }

    /** "Undeclared input fields never reach the validated data". */
    #[Test]
    public function anUndeclaredFieldNeverReachesTheTicket(): void
    {
        $response = $this->handle('POST', '/api/tickets', self::TICKET + ['status' => 'closed', 'escalated_at' => '2020-01-01 00:00:00'], self::JSON);

        self::assertSame(201, $response->getStatusCode());
        $ticket = Ticket::find((int) $this->json($response)['id']);
        self::assertNotNull($ticket);
        self::assertNotSame('closed', $ticket->status);
        self::assertNull($ticket->escalated_at);
    }

    /** "The session cookie is HttpOnly, SameSite=Lax and Secure over HTTPS" and "The XSRF-TOKEN cookie is Secure on a secure request". */
    #[Test]
    public function cookiesCarryTheirFlags(): void
    {
        $this->signOut();
        $login = $this->handle('POST', '/login', ['email' => UserSeeder::AGENT_EMAIL, 'password' => self::password()]);
        self::assertSame(303, $login->getStatusCode());

        $session = $this->cookie($login, $this->session()->getName());
        self::assertTrue($session->isHttpOnly());
        self::assertSame(Cookie::SAMESITE_LAX, $session->getSameSite());
        self::assertFalse($session->isSecure(), 'not Secure over plain HTTP');

        $plain = $this->cookie($this->handle('GET', '/help'), 'XSRF-TOKEN');
        self::assertFalse($plain->isSecure());
        self::assertFalse($plain->isHttpOnly(), 'the client reads the token cookie');

        $secure = $this->cookie($this->handle('GET', '/help', [], ['HTTPS' => 'on']), 'XSRF-TOKEN');
        self::assertTrue($secure->isSecure());
    }

    /** "Login regenerates the session id and the CSRF tokens" and "Logout invalidates the session". */
    #[Test]
    public function loginRotatesTheSessionAndTheTokenAndLogoutInvalidatesIt(): void
    {
        $this->signOut();
        $sessionBefore = $this->session()->getId();
        $tokenBefore = $this->csrfToken();

        $this->handle('POST', '/login', ['email' => UserSeeder::AGENT_EMAIL, 'password' => self::password()]);

        self::assertNotSame($sessionBefore, $this->session()->getId());
        $stale = $this->handle('POST', '/api/tickets', self::TICKET, self::JSON + ['HTTP_X_CSRF_TOKEN' => $tokenBefore], [], false);
        self::assertSame(403, $stale->getStatusCode(), 'the token from before the login is refused');
        self::assertSame('csrf_token_mismatch', $this->json($stale)['error']);
        self::assertSame(0, Ticket::query()->where('subject', self::TICKET['subject'])->count(), 'the refused request created no ticket');
        self::assertSame(201, $this->handle('POST', '/api/tickets', self::TICKET, self::JSON)->getStatusCode());

        $sessionIn = $this->session()->getId();
        $this->handle('POST', '/logout');

        self::assertNotSame($sessionIn, $this->session()->getId());
        $after = $this->handle('GET', '/tickets', [], self::JSON);
        self::assertSame(401, $after->getStatusCode());
        self::assertSame('unauthorized', $this->json($after)['error']);
    }

    /** "A response that used the session is Cache-Control private". */
    #[Test]
    public function aResponseThatUsedTheSessionIsPrivate(): void
    {
        $cacheControl = (string) $this->handle('GET', '/tickets', [], self::JSON)->headers->get('Cache-Control');

        self::assertStringContainsString('private', $cacheControl);
        self::assertStringNotContainsString('public', $cacheControl);
    }

    protected function extraModules(): array
    {
        return [AccessProbeModule::class];
    }

    private function cookie(Response $response, string $name): Cookie
    {
        foreach ($response->headers->getCookies() as $cookie) {
            if ($cookie->getName() === $name) {
                return $cookie;
            }
        }

        self::fail('The response sets no ' . $name . ' cookie.');
    }
}
