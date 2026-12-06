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

namespace Middag\Demo\Helpdesk\Tests\Shells\Standalone;

use FilesystemIterator;
use Middag\Demo\Helpdesk\Security\AccessCapability;
use Middag\Demo\Helpdesk\Security\SuperviseCapability;
use Middag\Demo\Helpdesk\Shell\Standalone\Entity\User;
use Middag\Demo\Helpdesk\Shell\Standalone\Http\LoginController;
use Middag\Demo\Helpdesk\Shell\Standalone\Persistence\UserRepository;
use Middag\Demo\Helpdesk\Shell\Standalone\Schema\DemoMigrationRunner;
use Middag\Demo\Helpdesk\Shell\Standalone\Seed\UserSeeder;
use Middag\Demo\Helpdesk\Tests\Support\DemoTestCase;
use Middag\Demo\Helpdesk\Tests\Support\Login\LoginSpyModule;
use Middag\Demo\Helpdesk\Tests\Support\Login\SpyPasswordHasher;
use Middag\Framework\Database\Contract\ConnectionAdapterInterface;
use Middag\Framework\Http\Auth\CapabilityRequirement;
use Middag\Framework\Http\Contract\AuthenticatorInterface;
use Middag\Framework\Http\Contract\CapabilityCheckerInterface;
use Middag\Framework\Http\Contract\CapabilityDefinitionInterface;
use Middag\Framework\Kernel\Container\TestServiceContainerPass;
use PhpToken;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Psr\Container\ContainerInterface;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use SplFileInfo;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\PasswordHasherInterface;
use Symfony\Contracts\Cache\CacheInterface;

/**
 * The security defaults of the standalone shell, over the compiled
 * composition: login is required by default, the login and logout posts need
 * a token, the login answers the same for an unknown user and a wrong
 * password at the cost of one verify() and no hash(), debits the throttle
 * before the password check, bounds its input, rehashes
 * and puts only name, email and capabilities on the session; the capability
 * keys come from the session and change at the next login; the install
 * creates no login, the seed needs debug, no password is a constant and no
 * container parameter holds a DSN or a secret.
 *
 * @internal
 */
#[CoversNothing]
final class StandaloneSecurityDefaultsTest extends DemoTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->spy()->reset();
    }

    #[Test]
    public function loginRequiredByDefault(): void
    {
        $page = $this->handle('GET', '/tickets');
        self::assertSame(Response::HTTP_SEE_OTHER, $page->getStatusCode());
        self::assertStringContainsString('/login', (string) $page->headers->get('Location'));

        self::assertSame(Response::HTTP_UNAUTHORIZED, $this->handle('GET', '/tickets', [], ['HTTP_ACCEPT' => 'application/json'])->getStatusCode());
        self::assertSame(Response::HTTP_OK, $this->handle('GET', '/login')->getStatusCode(), 'the login form stays public');
    }

    #[Test]
    public function anonymousPostNeedsToken(): void
    {
        $login = $this->handle('POST', '/login', ['email' => UserSeeder::AGENT_EMAIL, 'password' => self::password()], csrf: false);
        self::assertSame(Response::HTTP_FORBIDDEN, $login->getStatusCode(), 'the anonymous login post needs a token');
        self::assertFalse($this->auth()->check());

        $this->signIn(UserSeeder::AGENT_EMAIL);
        self::assertSame(Response::HTTP_FORBIDDEN, $this->handle('POST', '/logout', csrf: false)->getStatusCode(), 'the logout post needs a token');
        self::assertTrue($this->auth()->check());
    }

    #[Test]
    public function logoutIsPostOnly(): void
    {
        $this->signIn(UserSeeder::AGENT_EMAIL);

        self::assertSame(Response::HTTP_METHOD_NOT_ALLOWED, $this->handle('GET', '/logout')->getStatusCode());
        self::assertTrue($this->auth()->check(), 'a GET never signs out');
    }

    #[Test]
    public function passwordVerifyOrder(): void
    {
        $hasher = $this->spy();
        $hash = $hasher->hash('s3cret-pass');

        self::assertTrue($hasher->verify($hash, 's3cret-pass'));
        self::assertFalse($hasher->verify('s3cret-pass', $hash), 'hash and password swapped never verify');

        $stored = $this->user(UserSeeder::AGENT_EMAIL)->passwordHash;
        $hasher->reset();
        $response = $this->login(UserSeeder::AGENT_EMAIL, self::password());

        self::assertSame(Response::HTTP_SEE_OTHER, $response->getStatusCode());
        self::assertSame('/', $response->headers->get('Location'));
        self::assertTrue($this->auth()->check());
        self::assertSame('verify', $hasher->calls[0][0] ?? null, 'verify() is the first hasher call');
        self::assertSame([$stored, self::password()], $hasher->calls[0][1], 'the login passes the stored hash first');
    }

    #[Test]
    public function unknownUserAndWrongPasswordAnswerTheSame(): void
    {
        $unknown = $this->login('nobody@middag.io', 'whatever-pass');
        $unknownFlash = $this->session()->getFlashBag()->peekAll();
        $this->session()->getFlashBag()->clear();
        $wrong = $this->login(UserSeeder::SUPERVISOR_EMAIL, 'whatever-pass');

        self::assertSame($wrong->getStatusCode(), $unknown->getStatusCode());
        self::assertSame($wrong->headers->get('Location'), $unknown->headers->get('Location'));
        self::assertSame($this->session()->getFlashBag()->peekAll(), $unknownFlash);
        self::assertFalse($this->auth()->check());
    }

    #[Test]
    public function unknownUserStillRunsOneVerify(): void
    {
        $hasher = $this->spy();
        $dummy = $hasher->hash('dummy-password');
        $cache = $this->service(CacheInterface::class);
        $cache->delete(LoginController::DUMMY_HASH_CACHE_KEY);
        $cache->get(LoginController::DUMMY_HASH_CACHE_KEY, static fn (): string => $dummy);

        $hasher->reset();
        self::assertSame(Response::HTTP_SEE_OTHER, $this->login('nobody@middag.io', 'whatever-pass')->getStatusCode());
        self::assertNotContains('hash', $hasher->names(), 'the dummy hash comes from the app cache, never per request');
        self::assertSame(1, $this->verifies());
        self::assertSame([$dummy, 'whatever-pass'], $hasher->calls[array_search('verify', $hasher->names(), true)][1]);

        $this->login(UserSeeder::SUPERVISOR_EMAIL, 'whatever-pass');
        self::assertSame(2, $this->verifies(), 'a wrong password costs the same one verify()');
    }

    #[Test]
    public function repeatedFailuresAre429(): void
    {
        $hasher = $this->spy();

        // Inside verify(), the attempt under check is already debited.
        $limiter = $this->service('helpdesk.login_limiter.email_ip')->create(UserSeeder::AGENT_EMAIL . '|127.0.0.1');
        $remaining = [];
        $hasher->onVerify = static function () use ($limiter, &$remaining): void {
            $remaining[] = $limiter->consume(0)->getRemainingTokens();
        };

        for ($attempt = 0; $attempt < 5; ++$attempt) {
            self::assertSame(Response::HTTP_SEE_OTHER, $this->login(UserSeeder::AGENT_EMAIL, 'wrong-pass')->getStatusCode());
        }
        self::assertSame([4, 3, 2, 1, 0], $remaining, 'each attempt is debited before the password check');

        $hasher->reset();
        for ($attempt = 0; $attempt < 3; ++$attempt) {
            $blocked = $this->login(UserSeeder::AGENT_EMAIL, self::password());
            self::assertSame(Response::HTTP_TOO_MANY_REQUESTS, $blocked->getStatusCode());
            self::assertGreaterThan(0, (int) $blocked->headers->get('Retry-After'));
        }
        self::assertSame([], $hasher->names(), 'a refused attempt never reaches verify()');
        self::assertFalse($this->auth()->check());
    }

    #[Test]
    public function theIpLimiterIsConsumedFirst(): void
    {
        $ip = $this->service('helpdesk.login_limiter.ip')->create('127.0.0.1');
        $emailIp = $this->service('helpdesk.login_limiter.email_ip')->create(UserSeeder::AGENT_EMAIL . '|127.0.0.1');

        // A refused email|IP attempt has already debited the IP limiter.
        $emailIp->consume(5);
        self::assertSame(Response::HTTP_TOO_MANY_REQUESTS, $this->login(UserSeeder::AGENT_EMAIL, 'wrong-pass')->getStatusCode());
        self::assertSame(19, $ip->consume(0)->getRemainingTokens(), 'the IP limiter is consumed before the email|IP one');

        // A refused IP never touches the email|IP limiter of another account.
        $ip->consume(19);
        $other = $this->service('helpdesk.login_limiter.email_ip')->create(UserSeeder::SUPERVISOR_EMAIL . '|127.0.0.1');
        self::assertSame(Response::HTTP_TOO_MANY_REQUESTS, $this->login(UserSeeder::SUPERVISOR_EMAIL, 'wrong-pass')->getStatusCode());
        self::assertSame(5, $other->consume(0)->getRemainingTokens(), 'a refused IP leaves the email|IP limiter untouched');
        self::assertSame(0, $this->verifies());
    }

    #[Test]
    public function overlongPasswordIs422(): void
    {
        // Multi-byte characters: within the bound in characters, over it in bytes.
        $password = str_repeat('é', intdiv(PasswordHasherInterface::MAX_PASSWORD_LENGTH, 2) + 1);
        self::assertLessThanOrEqual(PasswordHasherInterface::MAX_PASSWORD_LENGTH, mb_strlen($password));

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $this->login(UserSeeder::AGENT_EMAIL, $password)->getStatusCode());
        self::assertSame(0, $this->verifies(), 'an over-long password never reaches the hasher');
        self::assertFalse($this->auth()->check());
    }

    #[Test]
    public function overlongEmailIs422(): void
    {
        $email = str_repeat('a', 250) . '@middag.io';

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $this->login($email, self::password())->getStatusCode());
        self::assertSame(0, $this->verifies());
        self::assertFalse($this->auth()->check());
    }

    #[Test]
    public function rehashWhenNeeded(): void
    {
        $users = $this->service(UserRepository::class);
        $weak = password_hash(self::password(), PASSWORD_BCRYPT, ['cost' => 4]);
        $users->save($this->user(UserSeeder::AGENT_EMAIL)->withPasswordHash($weak));
        self::assertTrue($this->service(PasswordHasherInterface::class)->needsRehash($weak));

        $this->login(UserSeeder::AGENT_EMAIL, self::password());

        $stored = $this->user(UserSeeder::AGENT_EMAIL)->passwordHash;
        self::assertTrue($this->auth()->check());
        self::assertNotSame($weak, $stored);
        self::assertFalse($this->service(PasswordHasherInterface::class)->needsRehash($stored));
        self::assertTrue($this->service(PasswordHasherInterface::class)->verify($stored, self::password()));
    }

    #[Test]
    public function loginAttributesHoldNoHash(): void
    {
        $this->login(UserSeeder::SUPERVISOR_EMAIL, self::password());

        $attributes = $this->auth()->user()['attributes'] ?? [];
        self::assertSame(['capabilities', 'email', 'name'], $this->sortedKeys($attributes));
        self::assertStringNotContainsString($this->user(UserSeeder::SUPERVISOR_EMAIL)->passwordHash, (string) json_encode($this->auth()->user()));
    }

    #[Test]
    public function superviseNeedsTheSessionKey(): void
    {
        $this->signIn(UserSeeder::AGENT_EMAIL);
        self::assertFalse($this->checker()->isGranted(CapabilityRequirement::from(SuperviseCapability::KEY)));
        self::assertSame(Response::HTTP_FORBIDDEN, $this->handle('GET', '/agents/1/panel', [], ['HTTP_ACCEPT' => 'application/json'])->getStatusCode());

        $this->signOut();
        $this->signIn(UserSeeder::SUPERVISOR_EMAIL);
        self::assertTrue($this->checker()->isGranted(CapabilityRequirement::from(SuperviseCapability::KEY)));
    }

    #[Test]
    public function seededKeysAreDefinitions(): void
    {
        $definitions = [];
        foreach (glob(self::projectRoot() . '/domain/Security/*.php') ?: [] as $file) {
            $class = 'Middag\Demo\Helpdesk\Security\\' . basename($file, '.php');
            if (is_subclass_of($class, CapabilityDefinitionInterface::class) && !(new ReflectionClass($class))->isAbstract()) {
                $definitions[] = (new $class())->capabilityReference()->key;
            }
        }
        self::assertContains(AccessCapability::KEY, $definitions);

        $seeded = [];
        foreach ($this->service(UserRepository::class)->findAll() as $user) {
            \assert($user instanceof User);
            array_push($seeded, ...$user->capabilities);
        }

        self::assertNotSame([], $seeded);
        self::assertSame([], array_values(array_diff($seeded, $definitions)), 'every seeded key is a definition key');
    }

    #[Test]
    public function capabilityChangeAppliesAtNextLogin(): void
    {
        $users = $this->service(UserRepository::class);
        $supervise = CapabilityRequirement::from(SuperviseCapability::KEY);
        $this->login(UserSeeder::AGENT_EMAIL, self::password());

        $users->save($this->user(UserSeeder::AGENT_EMAIL)->withCapabilities([AccessCapability::KEY, SuperviseCapability::KEY]));
        self::assertFalse($this->checker()->isGranted($supervise), 'a granted key waits for the next login');

        $this->handle('POST', '/logout');
        $this->login(UserSeeder::AGENT_EMAIL, self::password());
        self::assertTrue($this->checker()->isGranted($supervise));

        $users->save($this->user(UserSeeder::AGENT_EMAIL)->withCapabilities([AccessCapability::KEY]));
        self::assertTrue($this->checker()->isGranted($supervise), 'a revoked key stays until the next login');

        $this->handle('POST', '/logout');
        $this->login(UserSeeder::AGENT_EMAIL, self::password());
        self::assertFalse($this->checker()->isGranted($supervise));
    }

    #[Test]
    public function installCreatesNoLogin(): void
    {
        // A fresh composition opens a fresh in-memory database.
        $app = self::compose();
        $console = $app->console();
        $console->setAutoExit(false);
        self::assertSame(0, $console->run(new ArrayInput(['command' => 'install:db']), new NullOutput()));

        $connection = $this->locate($app->container(), ConnectionAdapterInterface::class);
        \assert($connection instanceof ConnectionAdapterInterface);
        self::assertSame(0, (int) ($connection->fetch('SELECT COUNT(*) AS n FROM standalone_users')['n'] ?? -1));
    }

    #[Test]
    public function seedRefusesWithoutDebug(): void
    {
        self::assertFalse($this->container->getParameter('kernel.debug'), 'the test composition runs without debug');
        $before = \count($this->service(UserRepository::class)->findAll());
        $this->service(UserRepository::class)->save($this->user(UserSeeder::SUPERVISOR_EMAIL)->withCapabilities([]));

        [$code, $output] = $this->console('seed:demo');

        self::assertSame(1, $code);
        self::assertStringContainsString('debug', $output);
        self::assertCount($before, $this->service(UserRepository::class)->findAll());
        self::assertSame([], $this->user(UserSeeder::SUPERVISOR_EMAIL)->capabilities, 'the refused seed changed nothing');
    }

    #[Test]
    public function noPasswordConstant(): void
    {
        $problems = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(self::projectRoot() . '/shells/standalone/src', FilesystemIterator::SKIP_DOTS)) as $file) {
            \assert($file instanceof SplFileInfo);
            $tokens = array_values(array_filter(PhpToken::tokenize((string) file_get_contents($file->getPathname())), static fn (PhpToken $t): bool => !$t->isIgnorable()));
            foreach ($tokens as $i => $token) {
                if ($token->is(T_CONST)) {
                    // const [type] NAME = value
                    $name = $tokens[$i + 2]->text === '=' ? $tokens[$i + 1]->text : $tokens[$i + 2]->text;
                    if (preg_match('/PASS(WORD)?|SECRET/i', $name) === 1) {
                        $problems[] = $file->getFilename() . ' declares the constant ' . $name;
                    }
                }
            }
        }
        self::assertSame([], $problems);

        // Without DEMO_USER_PASSWORD each seed generates its own password.
        $saved = getenv('DEMO_USER_PASSWORD');
        putenv('DEMO_USER_PASSWORD');
        unset($_ENV['DEMO_USER_PASSWORD'], $_SERVER['DEMO_USER_PASSWORD']);

        try {
            $generated = [];
            foreach ([1, 2] as $round) {
                $app = self::compose();
                $container = $app->container();
                DemoMigrationRunner::forConnection($this->locate($container, ConnectionAdapterInterface::class))->migrate();
                $seeder = $this->locate($container, UserSeeder::class);
                \assert($seeder instanceof UserSeeder);
                self::assertCount(3, $seeder->seed(), 'round ' . $round . ' seeds a fresh database');
                $generated[] = (string) $seeder->generatedPassword();
            }
        } finally {
            putenv('DEMO_USER_PASSWORD=' . $saved);
            $_ENV['DEMO_USER_PASSWORD'] = $_SERVER['DEMO_USER_PASSWORD'] = (string) $saved;
        }

        self::assertGreaterThanOrEqual(16, \strlen($generated[0]));
        self::assertNotSame($generated[0], $generated[1], 'no fixed fallback password');
    }

    #[Test]
    public function noSecretInContainerParameters(): void
    {
        \assert($this->container instanceof Container);
        $secrets = array_filter([
            self::password(),
            getenv('DATABASE_URL') ?: 'pdo-sqlite:///:memory:',
            getenv('MAILER_DSN') ?: null,
            getenv('HELPDESK_WEBHOOK_SECRET') ?: null,
        ]);

        $problems = [];
        foreach ($this->container->getParameterBag()->all() as $name => $value) {
            $text = (string) json_encode($value, JSON_UNESCAPED_SLASHES);
            if (preg_match('/(dsn|secret|password|database_url|mailer_url)/i', (string) $name) === 1) {
                $problems[] = 'the parameter ' . $name . ' is named as a secret';
            }
            foreach ($secrets as $secret) {
                if (str_contains($text, trim((string) json_encode($secret, JSON_UNESCAPED_SLASHES), '"'))) {
                    $problems[] = 'the parameter ' . $name . ' holds a DSN or a secret';
                }
            }
            if (preg_match('#"[a-z][a-z0-9+.-]*://[^"]*@#i', $text) === 1) {
                $problems[] = 'the parameter ' . $name . ' holds a DSN with credentials';
            }
        }

        self::assertSame([], $problems);
    }

    protected function signsIn(): bool
    {
        return false;
    }

    protected function extraModules(): array
    {
        return [LoginSpyModule::class];
    }

    private function spy(): SpyPasswordHasher
    {
        $hasher = $this->service(PasswordHasherInterface::class);
        self::assertInstanceOf(SpyPasswordHasher::class, $hasher);

        return $hasher;
    }

    private function verifies(): int
    {
        return \count(array_keys($this->spy()->names(), 'verify', true));
    }

    private function login(string $email, string $password): Response
    {
        return $this->handle('POST', '/login', ['email' => $email, 'password' => $password]);
    }

    private function auth(): AuthenticatorInterface
    {
        return $this->service(AuthenticatorInterface::class);
    }

    private function checker(): CapabilityCheckerInterface
    {
        return $this->service(CapabilityCheckerInterface::class);
    }

    private function user(string $email): User
    {
        $user = $this->service(UserRepository::class)->findByEmail($email);
        self::assertInstanceOf(User::class, $user);

        return $user;
    }

    /**
     * @param array<mixed> $values
     *
     * @return list<int|string>
     */
    private function sortedKeys(array $values): array
    {
        $keys = array_keys($values);
        sort($keys);

        return $keys;
    }

    private function locate(ContainerInterface $container, string $id): mixed
    {
        if ($container->has($id)) {
            return $container->get($id);
        }
        $locator = $container->get(TestServiceContainerPass::ID);
        \assert($locator instanceof ContainerInterface);

        return $locator->get($id);
    }
}
