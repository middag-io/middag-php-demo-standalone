<?php

declare(strict_types=1);

/**
 * middag-io/demo-standalone — standalone proof harness for the MIDDAG OSS stack.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

use Middag\Demo\Helpdesk\Form\AgentEntitySource;
use Middag\Demo\Helpdesk\Form\CustomerEntitySource;
use Middag\Demo\Helpdesk\Shell\Standalone\Config\DemoComponentContext;
use Middag\Demo\Helpdesk\Shell\Standalone\Logging\CleanLogsHandler;
use Middag\Demo\Helpdesk\Shell\Standalone\Mail\CaptureMailTransport;
use Middag\Demo\Helpdesk\Shell\Standalone\Maintenance\FlagFileMaintenanceGate;
use Middag\Framework\Form\EntitySourceRegistry;
use Middag\Framework\Http\Contract\AuthenticatorInterface;
use Middag\Framework\Kernel\Contract\HostComponentContextInterface;
use Middag\Framework\Kernel\Contract\MaintenanceGateInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\CacheStorage;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

use function Symfony\Component\DependencyInjection\Loader\Configurator\inline_service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\param;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

/*
 * The explicit definitions of the standalone shell (FW-025, step 4), loaded
 * after discovery. No environment value is read into a parameter: a secret
 * reaches a service through ConfigResolverInterface.
 */
return static function (ContainerConfigurator $container): void {
    $services = $container->services();
    $var = param('kernel.project_dir') . '/var';

    // The Inertia shared props of app.php read the composition's URL generator
    // and authenticator after create(); an InertiaConfiguration closure
    // receives the request but no service, and both are private.
    $services->alias('helpdesk.shell.url_generator', UrlGeneratorInterface::class)->public();
    $services->alias('helpdesk.shell.authenticator', AuthenticatorInterface::class)->public();

    // The standalone component, its asset version and base path.
    $services->set(HostComponentContextInterface::class, DemoComponentContext::class);

    // The maintenance state is a flag file under var/ (the fault-mode E2E toggles it).
    $services->set(MaintenanceGateInterface::class, FlagFileMaintenanceGate::class)
        ->args([$var . '/maintenance.flag']);

    // The entity sources of the ticket form's pickers.
    $services->set(EntitySourceRegistry::class, EntitySourceRegistry::class)
        ->call('register', ['helpdesk_customers', service(CustomerEntitySource::class)])
        ->call('register', ['helpdesk_agents', service(AgentEntitySource::class)]);

    // Old files of the standalone log directory.
    $services->set(CleanLogsHandler::class)
        ->autowire()
        ->autoconfigure()
        ->arg('$logDir', $var . '/log');

    // The login throttling of the standalone login: email plus client IP, and
    // client IP alone (DEMO-002, "Standalone login").
    $services->set('helpdesk.login_limiter.email_ip', RateLimiterFactory::class)
        ->args([['id' => 'login_email_ip', 'policy' => 'sliding_window', 'limit' => 5, 'interval' => '1 minute'], service('helpdesk.login_limiter.storage')]);
    $services->set('helpdesk.login_limiter.ip', RateLimiterFactory::class)
        ->args([['id' => 'login_ip', 'policy' => 'sliding_window', 'limit' => 20, 'interval' => '1 minute'], service('helpdesk.login_limiter.storage')]);
    $services->set('helpdesk.login_limiter.storage', CacheStorage::class)
        ->args([service('cache.app')]);

    // The capture transport is the composition's mail transport: it writes
    // each message to var/mail for the outbox when debug is on, in the test
    // environment or with MAIL_CAPTURE=1, and sends through the transport of
    // MAILER_DSN otherwise, built by the composition's options service, so the
    // DSN never becomes a container parameter.
    $services->set(TransportInterface::class, CaptureMailTransport::class)
        ->args([
            inline_service(TransportInterface::class)
                ->factory([service('middag.standalone.options'), 'mailerTransport'])
                ->args([service('event_dispatcher')->nullOnInvalid(), service(LoggerInterface::class)->nullOnInvalid()]),
            $var . '/mail', param('kernel.debug'), param('kernel.environment'),
        ]);
};
