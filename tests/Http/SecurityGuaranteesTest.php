<?php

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
 * The framework security guarantees (the numbered guarantees and the guarantee
 * index of the framework's API-STABILITY.md, "Security defaults") that the demo
 * exercises, one named test each, through the demo's own composition.
 *
 * @internal
 */
#[CoversNothing]
final class SecurityGuaranteesTest extends DemoTestCase
{
    private const array JSON = ['HTTP_ACCEPT' => 'application/json'];

    private const array TICKET = ['subject' => 'Guarantee probe', 'priority' => 'normal', 'channel' => 'web', 'customer_id' => 1];

    /** Guarantee #1: with an authenticator bound, a route without #[Auth] requires login. */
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
     * Guarantee #2, the side the demo exercises: every declaration has its port,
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

    /** Guarantee #3: an unsafe request that carries a session needs a valid CSRF token, and a refusal is 403, never 419. */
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
    }

    /** Guarantee index, "A server error shows no detail outside debug". */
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

    /** Guarantee index, "Undeclared input fields never reach the validated data". */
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

    /** Guarantee #8: the session and XSRF-TOKEN cookies carry their flags. */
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

    /** Guarantee #9: login rotates the session id and the CSRF token; logout invalidates the session. */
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
        self::assertSame(201, $this->handle('POST', '/api/tickets', self::TICKET, self::JSON)->getStatusCode());

        $sessionIn = $this->session()->getId();
        $this->handle('POST', '/logout');

        self::assertNotSame($sessionIn, $this->session()->getId());
        self::assertSame(401, $this->handle('GET', '/tickets', [], self::JSON)->getStatusCode());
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
