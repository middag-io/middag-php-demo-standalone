<?php

declare(strict_types=1);

/**
 * middag-io/demo-standalone — standalone proof harness for the MIDDAG OSS stack.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Demo\Helpdesk\Tests\Shells\Standalone;

use Middag\Demo\Helpdesk\Shell\Standalone\Entity\User;
use Middag\Demo\Helpdesk\Shell\Standalone\Http\LoginController;
use Middag\Demo\Helpdesk\Shell\Standalone\Persistence\UserRepository;
use Middag\Demo\Helpdesk\Shell\Standalone\Seed\UserSeeder;
use Middag\Demo\Helpdesk\Tests\Support\DemoTestCase;
use Middag\Demo\Helpdesk\Tests\Support\Login\LoginSpyModule;
use Middag\Demo\Helpdesk\Tests\Support\Login\SpyPasswordHasher;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\PasswordHasher\PasswordHasherInterface;
use Symfony\Contracts\Cache\CacheInterface;

/**
 * The security defaults of the standalone login, read through a spy hasher:
 * the order of the verify() arguments, the throttle debited before the
 * password check, and the unknown-email path that costs one verify() only.
 *
 * @internal
 */
#[CoversNothing]
final class StandaloneSecurityDefaultsTest extends DemoTestCase
{
    #[Test]
    public function passwordVerifyOrder(): void
    {
        $hasher = $this->spy();
        $hash = $hasher->hash('s3cret-pass');
        self::assertTrue($hasher->verify($hash, 's3cret-pass'));
        self::assertFalse($hasher->verify('s3cret-pass', $hash), 'hash and password swapped never verify');

        $user = $this->service(UserRepository::class)->findByEmail(UserSeeder::SUPERVISOR_EMAIL);
        self::assertInstanceOf(User::class, $user);

        $hasher->reset();
        $response = $this->handle('POST', '/login', ['email' => UserSeeder::SUPERVISOR_EMAIL, 'password' => UserSeeder::DEFAULT_PASSWORD]);

        self::assertSame(303, $response->getStatusCode());
        self::assertSame('/', $response->headers->get('Location'));
        self::assertSame('verify', $hasher->calls[0][0] ?? null);
        self::assertSame([$user->passwordHash, UserSeeder::DEFAULT_PASSWORD], $hasher->calls[0][1]);
    }

    #[Test]
    public function throttleIsDebitedBeforeThePasswordCheck(): void
    {
        $hasher = $this->spy();
        $hasher->reset();

        // Inside verify(), the attempt under check is already debited.
        $limiter = $this->service('helpdesk.login_limiter.email_ip')->create(UserSeeder::AGENT_EMAIL . '|127.0.0.1');
        $remaining = [];
        $hasher->onVerify = static function () use ($limiter, &$remaining): void {
            $remaining[] = $limiter->consume(0)->getRemainingTokens();
        };

        for ($attempt = 0; $attempt < 5; ++$attempt) {
            self::assertSame(303, $this->handle('POST', '/login', ['email' => UserSeeder::AGENT_EMAIL, 'password' => 'wrong'])->getStatusCode());
        }
        self::assertSame([4, 3, 2, 1, 0], $remaining);

        $hasher->reset();
        for ($attempt = 0; $attempt < 3; ++$attempt) {
            $refused = $this->handle('POST', '/login', ['email' => UserSeeder::AGENT_EMAIL, 'password' => UserSeeder::DEFAULT_PASSWORD]);
            self::assertSame(429, $refused->getStatusCode());
        }
        self::assertSame([], $hasher->names(), 'a refused attempt never reaches verify()');
    }

    #[Test]
    public function unknownEmailRunsOneVerifyAndNoHash(): void
    {
        $hasher = $this->spy();
        $dummy = $hasher->hash('dummy-password');
        $cache = $this->service(CacheInterface::class);
        $cache->delete(LoginController::DUMMY_HASH_CACHE_KEY);
        $cache->get(LoginController::DUMMY_HASH_CACHE_KEY, static fn (): string => $dummy);

        $hasher->reset();
        $response = $this->handle('POST', '/login', ['email' => 'someone-else@middag.io', 'password' => 'whatever']);

        self::assertSame(303, $response->getStatusCode());
        self::assertNotContains('hash', $hasher->names());
        self::assertSame(1, \count(array_keys($hasher->names(), 'verify', true)));
        self::assertSame([$dummy, 'whatever'], $hasher->calls[array_search('verify', $hasher->names(), true)][1]);
    }

    protected function extraModules(): array
    {
        return [LoginSpyModule::class];
    }

    protected function signsIn(): bool
    {
        return false;
    }

    private function spy(): SpyPasswordHasher
    {
        $hasher = $this->service(PasswordHasherInterface::class);
        self::assertInstanceOf(SpyPasswordHasher::class, $hasher);

        return $hasher;
    }
}
