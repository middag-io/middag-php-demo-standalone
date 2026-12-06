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

use Middag\Demo\Helpdesk\Shell\Standalone\Seed\UserSeeder;
use Middag\Demo\Helpdesk\Tests\Support\DemoTestCase;
use Middag\Framework\Http\Contract\AuthenticatorInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;

/**
 * Login over the framework's OSS auth primitive. DemoTestCase logs in a demo
 * user by default; these tests log out / back in to exercise the kernel's `#[Auth]`
 * gate, credential verification, and logout. Backend-only — the visual login is a
 * future custom @middag-io/react component.
 *
 * @internal
 */
#[CoversNothing]
final class AuthTest extends DemoTestCase
{
    #[Test]
    public function guardRedirectsAnonymousToLogin(): void
    {
        $this->auth()->logout();

        $response = $this->handle('GET', '/');

        self::assertSame(303, $response->getStatusCode());
        self::assertStringContainsString('/login', (string) $response->headers->get('Location'));
    }

    #[Test]
    public function loginPageIsPublicAndEmitsFormPanel(): void
    {
        $this->auth()->logout();

        $payload = $this->json($this->handle('GET', '/login', [], ['HTTP_X_INERTIA' => 'true']));
        $blocks = $payload['props']['contract']['layout']['regions']['content'] ?? [];

        self::assertContains('form_panel', array_column($blocks, 'type'));
    }

    #[Test]
    public function validCredentialsCreateSession(): void
    {
        $this->auth()->logout();

        $response = $this->handle('POST', '/login', ['email' => UserSeeder::SUPERVISOR_EMAIL, 'password' => self::password()]);

        self::assertSame(303, $response->getStatusCode());
        self::assertSame('/', $response->headers->get('Location'));
        self::assertTrue($this->auth()->check());
        self::assertSame(UserSeeder::SUPERVISOR_EMAIL, $this->auth()->user()['attributes']['email'] ?? null);
    }

    #[Test]
    public function invalidCredentialsRejected(): void
    {
        $this->auth()->logout();

        $response = $this->handle('POST', '/login', ['email' => UserSeeder::SUPERVISOR_EMAIL, 'password' => 'wrong-password']);

        self::assertSame(303, $response->getStatusCode());
        self::assertStringContainsString('/login', (string) $response->headers->get('Location'));
        self::assertFalse($this->auth()->check());
    }

    #[Test]
    public function anUnknownEmailGetsTheSameAnswerAsAWrongPassword(): void
    {
        $this->auth()->logout();

        $unknown = $this->handle('POST', '/login', ['email' => 'nobody@middag.io', 'password' => 'whatever']);
        $wrong = $this->handle('POST', '/login', ['email' => UserSeeder::SUPERVISOR_EMAIL, 'password' => 'whatever']);

        self::assertSame($wrong->getStatusCode(), $unknown->getStatusCode());
        self::assertSame($wrong->headers->get('Location'), $unknown->headers->get('Location'));
        self::assertFalse($this->auth()->check());
    }

    #[Test]
    public function repeatedFailuresAreThrottledWith429(): void
    {
        $this->auth()->logout();

        for ($attempt = 0; $attempt < 5; ++$attempt) {
            self::assertSame(303, $this->handle('POST', '/login', ['email' => UserSeeder::AGENT_EMAIL, 'password' => 'wrong'])->getStatusCode());
        }

        $blocked = $this->handle('POST', '/login', ['email' => UserSeeder::AGENT_EMAIL, 'password' => self::password()]);

        self::assertSame(429, $blocked->getStatusCode());
        self::assertNotNull($blocked->headers->get('Retry-After'));
        self::assertFalse($this->auth()->check());
    }

    #[Test]
    public function logoutClearsSession(): void
    {
        // setUp() already logged the demo user in.
        self::assertTrue($this->auth()->check());

        $response = $this->handle('POST', '/logout');

        self::assertSame(303, $response->getStatusCode());
        self::assertFalse($this->auth()->check());
    }

    private function auth(): AuthenticatorInterface
    {
        return $this->service(AuthenticatorInterface::class);
    }
}
