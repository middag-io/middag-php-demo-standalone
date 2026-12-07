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

use Middag\Demo\Helpdesk\Security\AccessCapability;
use Middag\Demo\Helpdesk\Security\SuperviseCapability;
use Middag\Demo\Helpdesk\Shell\Standalone\Entity\User;
use Middag\Demo\Helpdesk\Shell\Standalone\Persistence\UserRepository;
use Middag\Demo\Helpdesk\Shell\Standalone\Seed\UserSeeder;
use Middag\Demo\Helpdesk\Tests\Support\DemoTestCase;
use Middag\Framework\Http\Contract\AuthenticatorInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\PasswordHasher\PasswordHasherInterface;

/**
 * The seeded standalone logins (supervisor, agent, plain), each with its
 * stored capability keys, and the login that puts those keys on the session.
 *
 * @internal
 */
#[CoversNothing]
final class UserSeedTest extends DemoTestCase
{
    #[Test]
    public function seedCreatesTheSupervisorTheAgentAndThePlainLogin(): void
    {
        self::assertSame([AccessCapability::KEY, SuperviseCapability::KEY], $this->user(UserSeeder::SUPERVISOR_EMAIL)->capabilities);
        self::assertSame([AccessCapability::KEY], $this->user(UserSeeder::AGENT_EMAIL)->capabilities);
        self::assertSame([], $this->user(UserSeeder::PLAIN_EMAIL)->capabilities);
    }

    #[Test]
    public function seedIsIdempotentAndRestoresTheSeededCapabilities(): void
    {
        $users = $this->service(UserRepository::class);
        $users->save($this->user(UserSeeder::SUPERVISOR_EMAIL)->withCapabilities([]));

        self::assertSame([], $this->service(UserSeeder::class)->seed(), 'no login is created twice');
        self::assertCount(3, $users->findAll());
        self::assertSame([AccessCapability::KEY, SuperviseCapability::KEY], $this->user(UserSeeder::SUPERVISOR_EMAIL)->capabilities);
    }

    #[Test]
    public function theStoredHashNeverLeavesTheRepositoryThroughSerialization(): void
    {
        $user = $this->user(UserSeeder::AGENT_EMAIL);

        self::assertStringNotContainsString($user->passwordHash, (string) json_encode($user));
    }

    #[Test]
    public function loginPutsTheStoredCapabilitiesOnTheSession(): void
    {
        $auth = $this->service(AuthenticatorInterface::class);

        $auth->logout();
        $this->handle('POST', '/login', ['email' => UserSeeder::AGENT_EMAIL, 'password' => self::password()]);
        self::assertSame(UserSeeder::AGENT_EMAIL, $this->signedInUser()['attributes']['email'] ?? null);
        self::assertSame([AccessCapability::KEY], $this->signedInUser()['attributes']['capabilities'] ?? null);

        $auth->logout();
        $this->handle('POST', '/login', ['email' => UserSeeder::SUPERVISOR_EMAIL, 'password' => self::password()]);
        self::assertSame([AccessCapability::KEY, SuperviseCapability::KEY], $this->signedInUser()['attributes']['capabilities'] ?? null);
    }

    #[Test]
    public function theSeededAgentIsDeniedTheSupervisorSurface(): void
    {
        $this->service(AuthenticatorInterface::class)->logout();
        $this->handle('POST', '/login', ['email' => UserSeeder::AGENT_EMAIL, 'password' => self::password()]);

        $props = $this->json($this->handle('GET', '/agents', [], ['HTTP_X_INERTIA' => 'true']))['props'];
        $table = $props['contract']['layout']['regions']['content'][0]['data'] ?? [];

        self::assertArrayNotHasKey('editablePanel', $props);
        self::assertArrayNotHasKey('rowActions', $table);
        self::assertContains('name', array_column($table['columns'] ?? [], 'key'));
        self::assertNotContains('email', array_column($table['columns'] ?? [], 'key'));
        self::assertSame(403, $this->handle('GET', '/agents/1/panel', [], ['HTTP_ACCEPT' => 'application/json'])->getStatusCode());
        self::assertSame(403, $this->handle('POST', '/agents/1/panel', ['name' => 'Nope', 'role' => 'agent'], ['HTTP_ACCEPT' => 'application/json'])->getStatusCode());
    }

    #[Test]
    public function thePlainLoginWithoutCapabilitiesIsDeniedTheHelpDesk(): void
    {
        $this->signOut();
        $this->signIn(UserSeeder::PLAIN_EMAIL);

        self::assertSame(403, $this->handle('GET', '/tickets', [], ['HTTP_ACCEPT' => 'application/json'])->getStatusCode());
        self::assertSame(200, $this->handle('GET', '/help')->getStatusCode(), 'the public help page stays open');
    }

    #[Test]
    public function userCreateRefusesAnUnknownCapabilityAndCreatesAValidLogin(): void
    {
        $tester = new CommandTester($this->app->console()->find('user:create'));

        self::assertSame(1, $tester->execute(['email' => 'ops@middag.io', 'name' => 'Ops', '--capability' => ['helpdesk:root']]));
        self::assertStringContainsString('Unknown capability key', $tester->getDisplay());

        $tester->setInputs(['a-long-pass']);
        self::assertSame(0, $tester->execute(['email' => 'Ops@middag.io', 'name' => 'Ops', '--capability' => [AccessCapability::KEY]]));

        $user = $this->user('ops@middag.io');
        self::assertSame([AccessCapability::KEY], $user->capabilities);
        self::assertTrue($this->service(PasswordHasherInterface::class)->verify($user->passwordHash, 'a-long-pass'));
    }

    private function user(string $email): User
    {
        $user = $this->service(UserRepository::class)->findByEmail($email);
        self::assertInstanceOf(User::class, $user);

        return $user;
    }
}
