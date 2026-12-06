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
use Middag\Demo\Helpdesk\Shell\Standalone\Config\DemoComponentContext;
use Middag\Demo\Helpdesk\Shell\Standalone\Config\DemoEnv;
use Middag\Demo\Helpdesk\Shell\Standalone\HelpdeskStandaloneModule;
use Middag\Demo\Helpdesk\Shell\Standalone\Http\ErrorPageRenderer;
use Middag\Demo\Helpdesk\Shell\Standalone\Logging\LevelFilteringLogger;
use Middag\Framework\Http\Attribute\Cors;
use Middag\Framework\Http\Auth\SessionAuthenticator;
use Middag\Framework\Http\Inertia\InertiaConfiguration;
use Middag\Framework\Http\Security\AccessDefault;
use Middag\Framework\Kernel\Module\AbstractModule;
use Middag\Framework\Runtime\RateLimitPolicy;
use Middag\Framework\Runtime\StandaloneApp;
use Symfony\Component\HttpFoundation\Response;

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

    $inertia = new InertiaConfiguration(
        version: (new DemoComponentContext())->assetVersion(),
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
    );

    return StandaloneApp::create(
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
};
