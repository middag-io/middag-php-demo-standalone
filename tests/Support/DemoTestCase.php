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

namespace Middag\Demo\Helpdesk\Tests\Support;

use Closure;
use Middag\Demo\Helpdesk\Persistence\Repository\HelpdeskRepositories;
use Middag\Demo\Helpdesk\Seed\HelpdeskSeeder;
use Middag\Demo\Helpdesk\Shell\Standalone\Persistence\UserRepository;
use Middag\Demo\Helpdesk\Shell\Standalone\Schema\DemoMigrationRunner;
use Middag\Demo\Helpdesk\Shell\Standalone\Seed\UserSeeder;
use Middag\Framework\Database\Contract\ConnectionAdapterInterface;
use Middag\Framework\Http\Contract\AuthenticatorInterface;
use Middag\Framework\Http\HttpKernelFactory;
use Middag\Framework\Kernel\Container\TestServiceContainerPass;
use Middag\Framework\Runtime\StandaloneApp;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Symfony\Component\Messenger\Transport\Receiver\ListableReceiverInterface;
use Symfony\Component\Messenger\Transport\Receiver\MessageCountAwareInterface;

/**
 * Base for harness tests. Builds the REAL composition (shells/standalone/app.php,
 * environment `test`) against an in-memory SQLite database — no mocks —,
 * installs the schema, seeds the logins and signs in the agent (helpdesk:access only), so each
 * test exercises the actual framework + ui stack.
 */
abstract class DemoTestCase extends TestCase
{
    protected StandaloneApp $app;

    protected ContainerInterface $container;

    /** @var array<string, string> cookies the previous responses set, sent back on the next request */
    private array $cookies = [];

    protected function setUp(): void
    {
        $this->app = self::compose($this->extraModules());
        $this->container = $this->app->container();
        $this->cookies = [];

        DemoMigrationRunner::forConnection($this->service(ConnectionAdapterInterface::class))->migrate();
        $this->service(UserSeeder::class)->seed();

        if ($this->seedsHelpdesk()) {
            HelpdeskSeeder::seed(HelpdeskRepositories::on($this->service(ConnectionAdapterInterface::class)));
        }

        if ($this->signsIn()) {
            $this->signIn(UserSeeder::AGENT_EMAIL);
        }
    }

    /**
     * Build the test composition.
     *
     * @param list<class-string> $extraModules appended after the shell modules
     */
    public static function compose(array $extraModules = []): StandaloneApp
    {
        /** @var Closure(?string=, list<class-string>=): StandaloneApp $factory */
        $factory = require self::projectRoot() . '/shells/standalone/app.php';

        return $factory('test', $extraModules);
    }

    /** The password of the seeded logins: DEMO_USER_PASSWORD, set by tests/bootstrap.php. */
    public static function password(): string
    {
        $password = getenv('DEMO_USER_PASSWORD');
        \assert(\is_string($password) && $password !== '');

        return $password;
    }

    public static function projectRoot(): string
    {
        return \dirname(__DIR__, 2);
    }

    /**
     * The test-only modules setUp() appends to the composition.
     *
     * @return list<class-string>
     */
    protected function extraModules(): array
    {
        return [];
    }

    /** Whether setUp() seeds the help-desk sample data. */
    protected function seedsHelpdesk(): bool
    {
        return false;
    }

    /** Whether setUp() signs the agent in. */
    protected function signsIn(): bool
    {
        return true;
    }

    /**
     * A service of the compiled container, public or private: a private one
     * is read through the framework's test locator, which the `test`
     * environment adds and which lists only the services that survive removal.
     *
     * @template T of object
     *
     * @param class-string<T>|string $id
     *
     * @return ($id is class-string<T> ? T : mixed)
     */
    protected function service(string $id): mixed
    {
        if ($this->container->has($id)) {
            return $this->container->get($id);
        }

        $locator = $this->container->get(TestServiceContainerPass::ID);
        \assert($locator instanceof ContainerInterface);

        return $locator->get($id);
    }

    protected function session(): SessionInterface
    {
        $session = $this->container->get(HttpKernelFactory::SESSION_ID);
        \assert($session instanceof SessionInterface);

        return $session;
    }

    /**
     * Sign a seeded login in, as the login controller does.
     */
    protected function signIn(string $email): void
    {
        $user = $this->service(UserRepository::class)->findByEmail($email);
        self::assertNotNull($user, $email . ' is seeded');

        $this->service(AuthenticatorInterface::class)->login((int) $user->getId(), [
            'name' => $user->name,
            'email' => $user->email,
            'capabilities' => $user->capabilities,
        ]);
    }

    protected function signOut(): void
    {
        $this->service(AuthenticatorInterface::class)->logout();
    }

    /**
     * A valid CSRF token for the current session: the readable XSRF-TOKEN
     * cookie a reading response sets, as a browser client echoes it.
     */
    protected function csrfToken(): string
    {
        // Read it fresh: a login or a logout clears the token storage.
        $this->handle('GET', '/help');

        return $this->cookies['XSRF-TOKEN'] ?? '';
    }

    /**
     * Run a request through the composition's HTTP kernel, then terminate it.
     * Unsafe methods carry a valid CSRF token unless `$csrf` is false.
     *
     * @param array<string, mixed> $params
     * @param array<string, mixed> $server
     * @param array<string, mixed> $files  uploaded files, keyed by field name
     */
    protected function handle(string $method, string $path, array $params = [], array $server = [], array $files = [], bool $csrf = true): Response
    {
        if ($csrf && \in_array(strtoupper($method), ['POST', 'PUT', 'PATCH', 'DELETE'], true) && !isset($server['HTTP_X_CSRF_TOKEN'])) {
            $server['HTTP_X_CSRF_TOKEN'] = $this->csrfToken();
        }

        return $this->send(Request::create($path, $method, $params, [], $files, $server));
    }

    /**
     * Run a built request through the composition's HTTP kernel, then
     * terminate it, as a browser sends it: with the cookies the previous
     * responses set (a cookie the request carries wins), keeping the ones this
     * response sets.
     */
    protected function send(Request $request): Response
    {
        foreach ($this->cookies as $name => $value) {
            if (!$request->cookies->has($name)) {
                $request->cookies->set($name, $value);
            }
        }

        $response = $this->app->handle($request);
        $this->app->terminate($request, $response);

        foreach ($response->headers->getCookies() as $cookie) {
            $this->cookies[$cookie->getName()] = (string) $cookie->getValue();
        }

        return $response;
    }

    /**
     * Read the identity as the next request of the test sees it. The
     * authenticator never starts a session to say who is acting: outside a
     * request it reads none, and in one it reads the session the request's
     * cookie names. So the read runs under a request that carries the cookies
     * the previous responses set, and the request leaves the stack afterwards.
     *
     * @template T
     *
     * @param Closure(AuthenticatorInterface): T $read
     *
     * @return T
     */
    protected function asNextRequest(Closure $read): mixed
    {
        $stack = $this->service(HttpKernelFactory::REQUEST_STACK_ID);
        \assert($stack instanceof RequestStack);

        $stack->push(Request::create('/', 'GET', [], $this->cookies));

        try {
            return $read($this->service(AuthenticatorInterface::class));
        } finally {
            $stack->pop();
        }
    }

    /** Whether the next request of the test is signed in. */
    protected function signedIn(): bool
    {
        return $this->asNextRequest(static fn (AuthenticatorInterface $auth): bool => $auth->check());
    }

    /**
     * The id of the user the next request of the test is signed in as.
     */
    protected function signedInId(): int|string|null
    {
        return $this->asNextRequest(static fn (AuthenticatorInterface $auth): int|string|null => $auth->id());
    }

    /**
     * The session record of the user the next request of the test is signed
     * in as, or null.
     *
     * @return null|array<string, mixed>
     */
    protected function signedInUser(): ?array
    {
        return $this->asNextRequest(static fn (AuthenticatorInterface $auth): ?array => $auth->user());
    }

    /**
     * Run a console command of the composition.
     *
     * @param array<string, mixed> $input
     *
     * @return array{int, string} the exit code and the output
     */
    protected function console(string $command, array $input = []): array
    {
        $console = $this->app->console();
        $console->setAutoExit(false);

        $output = new BufferedOutput();
        $code = $console->run(new ArrayInput(['command' => $command] + $input), $output);

        return [$code, $output->fetch()];
    }

    /**
     * The messages waiting in a transport of the composition.
     */
    protected function queued(string $transport = 'async'): int
    {
        $receiver = $this->service('messenger.transport.' . $transport);
        \assert($receiver instanceof MessageCountAwareInterface);

        return $receiver->getMessageCount();
    }

    /**
     * The messages of one class waiting on a transport, listed without
     * claiming them.
     *
     * @param class-string $class
     */
    protected function queuedOf(string $class, string $transport = 'async'): int
    {
        $receiver = $this->service('messenger.transport.' . $transport);
        \assert($receiver instanceof ListableReceiverInterface);

        $count = 0;
        foreach ($receiver->all() as $envelope) {
            if ($envelope->getMessage() instanceof $class) {
                ++$count;
            }
        }

        return $count;
    }

    /**
     * Drain a transport through the composition's own worker command
     * (`messenger:consume`), as the standalone worker does.
     *
     * @return string the worker output
     */
    protected function drain(string $transport = 'async', int $limit = 10): string
    {
        [$code, $output] = $this->console('messenger:consume', ['receivers' => [$transport], '--limit' => (string) $limit, '--time-limit' => '1', '--sleep' => '0.05']);
        self::assertSame(0, $code, $output);

        return $output;
    }

    /**
     * Drain a transport round after round until $done answers true or the
     * rounds run out, for a test that waits out the retry delays of the
     * strategy. How many rounds that takes depends on the wall clock, so the
     * worker's exit codes are checked once, after the loop: the test makes
     * the same number of assertions however fast the machine is.
     *
     * @param Closure(): bool $done
     */
    protected function drainUntil(Closure $done, string $transport = 'async', int $rounds = 15): void
    {
        $failures = [];

        for ($round = 0; $round < $rounds && !$done(); ++$round) {
            [$code, $output] = $this->console('messenger:consume', ['receivers' => [$transport], '--limit' => '10', '--time-limit' => '1', '--sleep' => '0.05']);

            if ($code !== 0) {
                $failures[] = $output;
            }
        }

        self::assertSame([], $failures, 'every worker round exits with 0');
    }

    /** @return array<string, mixed> */
    protected function json(Response $response): array
    {
        return (array) json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * The Inertia page of a first-visit HTML response.
     *
     * @return array<string, mixed>
     */
    protected function inertiaPage(Response $response): array
    {
        $html = (string) $response->getContent();
        self::assertSame(1, preg_match('#<script data-page="middag-app" type="application/json">(.*?)</script>#s', $html, $match), 'The response carries the Inertia page.');

        return (array) json_decode(str_replace('<\/', '</', $match[1]), true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * The field nodes of a rendered form schema, flattened out of the section and
     * group nodes that hold them, in document order.
     *
     * @param array<int, mixed> $schema
     *
     * @return list<array<string, mixed>>
     */
    protected static function fieldNodes(array $schema): array
    {
        /** @var array<int, mixed> $schema */
        $schema = json_decode(json_encode($schema, JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR);
        $fields = [];
        foreach ($schema as $node) {
            if (!\is_array($node)) {
                continue;
            }
            if (\is_array($node['children'] ?? null)) {
                $fields = [...$fields, ...self::fieldNodes($node['children'])];
            } elseif (($node['kind'] ?? null) === 'field') {
                $fields[] = $node;
            }
        }

        return $fields;
    }
}
