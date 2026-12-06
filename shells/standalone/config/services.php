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
use Middag\Demo\Helpdesk\Persistence\HelpdeskEntityTypes;
use Middag\Demo\Helpdesk\Shell\Standalone\Config\DemoComponentContext;
use Middag\Demo\Helpdesk\Shell\Standalone\Logging\CleanLogsHandler;
use Middag\Demo\Helpdesk\Shell\Standalone\Mail\CaptureMailTransport;
use Middag\Demo\Helpdesk\Shell\Standalone\Maintenance\FlagFileMaintenanceGate;
use Middag\Framework\Filesystem\Contract\FilesystemInterface;
use Middag\Framework\Filesystem\LocalFilesystem;
use Middag\Framework\Form\EntitySourceRegistry;
use Middag\Framework\Kernel\Bootstrap\EnvConfigResolver;
use Middag\Framework\Kernel\Contract\ConfigResolverInterface;
use Middag\Framework\Kernel\Contract\HookManagerInterface;
use Middag\Framework\Kernel\Contract\HostComponentContextInterface;
use Middag\Framework\Kernel\Contract\MaintenanceGateInterface;
use Middag\Framework\Kernel\Manager\HookManager;
use Middag\Framework\Observability\Contract\ProfileCollectorInterface;
use Middag\Framework\Observability\ProfileCollector;
use Middag\Framework\Persistence\Contract\EntityTypeRegistryInterface;
use Middag\Framework\Persistence\Entity\EntityTypeRegistry;
use Middag\Framework\Security\Contract\SignatureVerifierInterface;
use Middag\Framework\Security\Enum\SignatureEncoding;
use Middag\Framework\Security\HmacSignatureVerifier;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\CacheStorage;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\RouteCollection;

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

    // The composition registers the route collection and the request context;
    // the URL generator over them backs redirectToRoute(), generateUrl() and the
    // Inertia redirects (app.php reads it by id, so it is public).
    $services->set(UrlGeneratorInterface::class, UrlGenerator::class)
        ->args([service(RouteCollection::class), service(RequestContext::class)])
        ->public();

    // String hooks (FW-007) and the env-backed configuration port.
    $services->set(HookManagerInterface::class, HookManager::class)
        ->args([service('logger')->nullOnInvalid(), 100]);
    $services->alias(HookManager::class, HookManagerInterface::class);
    $services->set(ConfigResolverInterface::class, EnvConfigResolver::class);

    // The standalone component, its asset version and base path.
    $services->set(HostComponentContextInterface::class, DemoComponentContext::class);

    // The maintenance state is a flag file under var/ (the fault-mode E2E toggles it).
    $services->set(MaintenanceGateInterface::class, FlagFileMaintenanceGate::class)
        ->args([$var . '/maintenance.flag']);

    // The attachment store, under var/ (the web server does not serve it).
    $services->set(FilesystemInterface::class, LocalFilesystem::class)
        ->args([$var . '/files']);

    // Outbound webhooks are signed (HMAC-SHA256, hex).
    $services->set(SignatureVerifierInterface::class, HmacSignatureVerifier::class)
        ->args(['sha256', SignatureEncoding::Hex]);

    // The entity sources of the ticket form's pickers.
    $services->set(EntitySourceRegistry::class, EntitySourceRegistry::class)
        ->call('register', ['helpdesk_customers', service(CustomerEntitySource::class)])
        ->call('register', ['helpdesk_agents', service(AgentEntitySource::class)]);

    // The entity types of the help-desk models, registered when the registry is built.
    $services->set(EntityTypeRegistryInterface::class, EntityTypeRegistry::class)
        ->configurator([HelpdeskEntityTypes::class, 'configure']);

    // The profile sink of the bus middleware (each dispatch is timed).
    $services->set(ProfileCollectorInterface::class, ProfileCollector::class);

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

    // The capture transport decorates the composition's mail transport: it
    // writes each message to var/mail for the outbox when debug is on, in the
    // test environment or with MAIL_CAPTURE=1, and sends through the inner
    // transport otherwise.
    $services->set(CaptureMailTransport::class)
        ->decorate(TransportInterface::class)
        ->args([service('.inner'), $var . '/mail', param('kernel.debug'), param('kernel.environment')]);
};
