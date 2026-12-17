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

use Middag\Demo\Helpdesk\HelpdeskModule;
use Middag\Demo\Helpdesk\Shell\Standalone\Config\DemoEnv;
use Middag\Demo\Helpdesk\Shell\Standalone\HelpdeskStandaloneModule;
use Middag\Demo\Helpdesk\Shell\Standalone\Http\ErrorPageRenderer;
use Middag\Demo\Helpdesk\Shell\Standalone\Http\InertiaHtmlPage;
use Middag\Demo\Helpdesk\Shell\Standalone\Logging\LevelFilteringLogger;
use Middag\Framework\Http\Attribute\Cors;
use Middag\Framework\Http\Auth\SessionAuthenticator;
use Middag\Framework\Http\Security\AccessDefault;
use Middag\Framework\Kernel\Module\AbstractModule;
use Middag\Framework\Runtime\RateLimitPolicy;
use Middag\Framework\Runtime\SecurityHeaders;
use Middag\Framework\Runtime\StandaloneApp;

/*
 * The standalone composition: the one StandaloneApp::create() call and the
 * only place its options are built. public/index.php, bin/console,
 * bin/debug.php and the tests require this file and call the closure with the
 * environment (null reads APP_ENV) and, for the test suite only, extra modules.
 *
 * @return Closure(?string=, list<class-string<AbstractModule>>=): StandaloneApp
 */
return static function (?string $environment = null, array $extraModules = []): StandaloneApp {
    DemoEnv::load(__DIR__, $environment);
    $debug = DemoEnv::flag('APP_DEBUG');
    $rateLimit = (int) DemoEnv::get('RATE_LIMIT', '600');

    return StandaloneApp::create(
        projectDir: __DIR__,
        debug: $debug,
        authenticator: SessionAuthenticator::class,
        accessDefault: AccessDefault::RequireLogin,
        environment: $environment ?? DemoEnv::get('APP_ENV', 'dev'),
        trustedProxies: DemoEnv::list('TRUSTED_PROXIES'),
        trustedHosts: DemoEnv::list('TRUSTED_HOSTS') ?: ($debug ? [] : ['^localhost$', '^127\.0\.0\.1$']),
        renderer: new ErrorPageRenderer($debug),
        logger: LevelFilteringLogger::create(__DIR__ . '/var/log', (string) DemoEnv::get('LOG_LEVEL', 'debug')),
        modules: [HelpdeskModule::class, HelpdeskStandaloneModule::class, ...array_values($extraModules)],
        transports: ['async' => 'doctrine://default?queue_name=async&table_name=messenger_messages', 'failed' => 'doctrine://default?queue_name=failed&table_name=messenger_messages'],
        failureTransport: 'failed',
        databaseUrl: DemoEnv::get('DATABASE_URL', 'pdo-sqlite:///' . __DIR__ . '/var/demo.sqlite'),
        mailerDsn: (string) DemoEnv::get('MAILER_DSN', 'null://null'),
        // Proves the global CORS option: it adds the CORS headers to a simple
        // cross-origin request and never answers a preflight, which only a
        // route with #[Cors] does (FW-025). The Vite dev server runs on mock
        // adapters and calls no API, so it needs neither.
        cors: new Cors(origins: ['http://localhost:5173'], methods: ['GET', 'POST'], headers: ['Content-Type', 'Accept', 'X-CSRF-Token'], maxAge: 600),
        rateLimit: $rateLimit > 0 ? new RateLimitPolicy($rateLimit) : null,
        securityHeaders: new SecurityHeaders(frameAncestors: ["'self'"], referrerPolicy: 'strict-origin-when-cross-origin', hstsMaxAge: 31536000),
        inertia: InertiaHtmlPage::configuration(),
    );
};
