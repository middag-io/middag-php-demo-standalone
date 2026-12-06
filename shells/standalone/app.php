<?php

declare(strict_types=1);

/**
 * middag-io/demo-standalone — standalone proof harness for the MIDDAG OSS stack.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

use Middag\Demo\Helpdesk\HelpdeskModule;
use Middag\Demo\Helpdesk\Page\HelpdeskNavigationRegistry;
use Middag\Demo\Helpdesk\Shell\Standalone\Config\DemoComponentContext;
use Middag\Demo\Helpdesk\Shell\Standalone\Config\DemoEnv;
use Middag\Demo\Helpdesk\Shell\Standalone\HelpdeskStandaloneModule;
use Middag\Demo\Helpdesk\Shell\Standalone\Http\ErrorPageRenderer;
use Middag\Demo\Helpdesk\Shell\Standalone\Logging\LevelFilteringLogger;
use Middag\Framework\Http\Attribute\Cors;
use Middag\Framework\Http\Auth\SessionAuthenticator;
use Middag\Framework\Http\Contract\AuthenticatorInterface;
use Middag\Framework\Http\Inertia\InertiaConfiguration;
use Middag\Framework\Http\Security\AccessDefault;
use Middag\Framework\Kernel\Module\AbstractModule;
use Middag\Framework\Runtime\RateLimitPolicy;
use Middag\Framework\Runtime\StandaloneApp;
use Middag\Ui\Navigation\NavigationTree;
use Middag\Ui\Shared\Enum\ThemeMode;
use Middag\Ui\Shared\ValueObject\Identity;
use Middag\Ui\Shared\ValueObject\SharedAuth;
use Middag\Ui\Shared\ValueObject\SharedTheme;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/*
 * The standalone composition: the one StandaloneApp::create() call (FW-025)
 * and the only place its options are built. public/index.php, bin/console,
 * bin/debug.php and the tests require this file and call the closure.
 *
 * The closure takes the environment (null reads APP_ENV) and, for the test
 * suite only, extra modules appended after the shell module.
 *
 * @return Closure(?string=, list<class-string<AbstractModule>>=): StandaloneApp
 */
return static function (?string $environment = null, array $extraModules = []): StandaloneApp {
    $root = __DIR__;
    DemoEnv::load($root);

    $environment ??= DemoEnv::get('APP_ENV', 'dev');
    $debug = DemoEnv::flag('APP_DEBUG');
    $test = 'test' === $environment;

    // The shared props read the composition's authenticator and URL generator,
    // which exist only once create() has built the container: the closures
    // receive the request but no service of the composition, so app.php reads
    // them through the two public aliases of config/services.php.
    /** @var null|StandaloneApp $app */
    $app = null;
    $service = static function (string $id) use (&$app): object {
        if (!$app instanceof StandaloneApp) {
            throw new LogicException('A service of the composition is read before the composition exists.');
        }

        $resolved = $app->container()->get($id);
        \assert(\is_object($resolved));

        return $resolved;
    };
    $urls = static function () use ($service): UrlGeneratorInterface {
        $generator = $service('helpdesk.shell.url_generator');
        \assert($generator instanceof UrlGeneratorInterface);

        return $generator;
    };
    $user = static function () use ($service): ?array {
        $authenticator = $service('helpdesk.shell.authenticator');
        \assert($authenticator instanceof AuthenticatorInterface);

        return $authenticator->user();
    };

    $inertia = new InertiaConfiguration(
        version: (new DemoComponentContext())->assetVersion(),
        urlGenerator: static fn (string $route, array $params): string => $urls()->generate($route, $params),
        htmlBootstrap: static fn (array $page, string $json, string $attr): Response => new Response(
            '<!doctype html>'
            . '<html lang="en"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<title>middag help desk</title>'
            . '<link rel="stylesheet" href="/build/style.css">'
            . '</head><body>'
            // Inertia v3 reads the initial page from a JSON <script data-page>;
            // escape `</` so a string value cannot close the tag early.
            . '<script data-page="middag-app" type="application/json">' . str_replace('</', '<\/', $json) . '</script>'
            . '<div id="middag-app"></div>'
            . '<div id="middag-portals" class="middag-root"></div>'
            . '<script type="module" src="/build/app.js"></script>'
            . '</body></html>',
            200,
            ['Content-Type' => 'text/html; charset=utf-8'],
        ),
        appId: 'middag-app',
        sharedProps: [
            // The authenticated session record as the ui SharedAuth; a guest has none.
            'auth' => static function () use ($user): ?SharedAuth {
                $record = $user();

                if (!is_array($record)) {
                    return null;
                }

                /** @var array<string, mixed> $attributes */
                $attributes = is_array($record['attributes'] ?? null) ? $record['attributes'] : [];
                $email = (string) ($attributes['email'] ?? '');

                return new SharedAuth(
                    identity: new Identity(id: (string) ($record['id'] ?? ''), name: (string) ($attributes['name'] ?? ''), email: $email !== '' ? $email : null),
                    capabilities: array_values(array_map(strval(...), (array) ($attributes['capabilities'] ?? []))),
                    logoutUrl: '/logout',
                );
            },
            // The app navigation, only for a signed-in user (the login page uses
            // the chromeless auth shell).
            'navigation' => static function (Request $request) use ($user, $urls): NavigationTree {
                $record = $user();

                if (!is_array($record)) {
                    return new NavigationTree();
                }

                $capabilities = array_values(array_map(strval(...), (array) ($record['attributes']['capabilities'] ?? [])));

                return HelpdeskNavigationRegistry::tree($urls(), $capabilities, $request->getPathInfo());
            },
            'locale' => static fn (): string => 'en',
            'theme' => static fn (): SharedTheme => new SharedTheme(ThemeMode::Light),
        ],
    );

    $app = StandaloneApp::create(
        projectDir: $root,
        debug: $debug,
        authenticator: SessionAuthenticator::class,
        accessDefault: AccessDefault::RequireLogin,
        environment: $environment,
        trustedProxies: DemoEnv::list('TRUSTED_PROXIES'),
        trustedHosts: DemoEnv::list('TRUSTED_HOSTS') ?: ($debug ? [] : ['^localhost$', '^127\.0\.0\.1$']),
        renderer: new ErrorPageRenderer($debug),
        logger: LevelFilteringLogger::create($root . '/var/log', (string) DemoEnv::get('LOG_LEVEL', 'debug')),
        modules: [HelpdeskModule::class, HelpdeskStandaloneModule::class, ...$extraModules],
        transports: [
            'async' => 'doctrine://default?queue_name=async&table_name=messenger_messages',
            'failed' => 'doctrine://default?queue_name=failed&table_name=messenger_messages',
        ],
        failureTransport: 'failed',
        databaseUrl: DemoEnv::get('DATABASE_URL') ?? ($test ? 'pdo-sqlite:///:memory:' : 'pdo-sqlite:///' . $root . '/var/demo.sqlite'),
        mailerDsn: DemoEnv::get('MAILER_DSN', 'null://null') ?? 'null://null',
        // The Vite dev server origin may call the JSON API (FW-025 global CORS headers).
        cors: new Cors(origins: ['http://localhost:5173'], methods: ['GET', 'POST'], headers: ['Content-Type', 'Accept', 'X-CSRF-Token'], maxAge: 600),
        rateLimit: $test ? null : new RateLimitPolicy((int) (DemoEnv::get('RATE_LIMIT', '600') ?? '600')),
        inertia: $inertia,
    );

    return $app;
};
