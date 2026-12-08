<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 MIDDAG

declare(strict_types=1);

namespace Middag\Demo\Helpdesk\Shell\Moodle;

use local_middaghelpdesk\task\messenger_adhoc_task;
use Middag\Demo\Helpdesk\Form\AgentEntitySource;
use Middag\Demo\Helpdesk\Form\CustomerEntitySource;
use Middag\Demo\Helpdesk\HelpdeskModule;
use Middag\Demo\Helpdesk\Http\AgentController;
use Middag\Demo\Helpdesk\Http\AttachmentController;
use Middag\Demo\Helpdesk\Http\CustomerController;
use Middag\Demo\Helpdesk\Http\DashboardController;
use Middag\Demo\Helpdesk\Http\HelpController;
use Middag\Demo\Helpdesk\Http\ParityController;
use Middag\Demo\Helpdesk\Http\TicketApiController;
use Middag\Demo\Helpdesk\Http\TicketController;
use Middag\Demo\Helpdesk\Http\UiController;
use Middag\Demo\Helpdesk\Page\HelpdeskNavigationRegistry;
use Middag\Demo\Helpdesk\Page\HelpdeskSharedPropsProvider;
use Middag\Demo\Helpdesk\Shell\Moodle\Facade\HelpdeskFacade;
use Middag\Demo\Helpdesk\Shell\Moodle\Facade\HelpdeskHookFacade;
use Middag\Demo\Helpdesk\Shell\Moodle\Navigation\MoodleNavigation;
use Middag\Demo\Helpdesk\Shell\Moodle\Privacy\HelpdeskPrivacyRepository;
use Middag\Framework\Bus\DependencyInjection\MessengerConfigurator;
use Middag\Framework\Bus\DependencyInjection\MessengerDefinitions;
use Middag\Framework\Bus\DependencyInjection\MessengerOptions;
use Middag\Framework\Bus\DependencyInjection\TransportOptions;
use Middag\Framework\Filesystem\Contract\FilesystemInterface;
use Middag\Framework\Form\EntitySourceRegistry;
use Middag\Framework\Http\HttpKernelFactory;
use Middag\Framework\Http\Inertia\InertiaConfiguration;
use Middag\Framework\Kernel\Container\HostVisibilityPass;
use Middag\Framework\Kernel\Container\KernelPasses;
use Middag\Framework\Kernel\FrameworkDefaults;
use Middag\Framework\Kernel\Module\AbstractModule;
use Middag\Framework\Kernel\Module\ModuleLoader;
use Middag\Framework\Kernel\ServiceDiscovery;
use Middag\Framework\Security\Contract\SignatureVerifierInterface;
use Middag\Framework\Security\HmacSignatureVerifier;
use Middag\Framework\Shared\Util\Environment;
use Middag\Moodle\Bus\MoodleFailureTransport;
use Middag\Moodle\Cache\MoodleMucAdapter;
use Middag\Moodle\Filesystem\MoodledataFilesystem;
use Middag\Moodle\Http\Contract\RouterInterface;
use Middag\Moodle\Privacy\Contract\PrivacyRepositoryInterface;
use Middag\Moodle\Runtime\MoodleBootstrap;
use Middag\Moodle\Runtime\MoodleContainerCache;
use Middag\Moodle\Security\MoodleCapabilityMap;
use Middag\Moodle\Support\OutputSupport;
use Middag\Ui\Navigation\Contract\NavigationRegistryInterface;
use moodle_url;
use Psr\Clock\ClockInterface;
use Psr\Container\ContainerInterface;
use Symfony\Component\DependencyInjection\Attribute\Exclude;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface as SymfonyContainerInterface;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\RouteCollection;
use UnexpectedValueException;

/**
 * The composition root of the help-desk plugin (FW-015, MDL-026).
 *
 * The base kernel calls build() once, on the first boot of a request: on a
 * warm boot the container is the dump that MoodleContainerCache wrote under
 * `$CFG->localcachedir`; on a cold boot definitions() builds it in the order
 * of MDL-026, then it is compiled and dumped. The plugin directory never holds
 * the dump.
 */
#[Exclude]
final class Bootstrap
{
    /** The Messenger failure table of db/install.xml (MDL-027, item 28). */
    public const string FAILURE_TABLE = 'local_middaghelpdesk_failed';

    /** The MUC area of db/caches.php behind `cache.app`. */
    public const string CACHE_AREA = 'app';

    /** The mount id of the ui build on a Moodle page. */
    public const string APP_ID = 'local-middaghelpdesk-app';

    /** The asynchronous transport of the domain, stored as adhoc tasks. */
    public const string QUEUE = 'async';

    /** The ui build under the plugin directory, read through its Vite manifest. */
    public const string UI_DIRECTORY = 'ui/dist';

    /**
     * The closed module list: the domain's module, then the shell's.
     *
     * @var list<class-string<AbstractModule>>
     */
    public const array MODULES = [HelpdeskModule::class, HelpdeskMoodleModule::class];

    /**
     * The controllers of domain/Http whose #[Route] the router reads.
     *
     * @var list<class-string>
     */
    public const array CONTROLLERS = [
        AgentController::class,
        AttachmentController::class,
        CustomerController::class,
        DashboardController::class,
        HelpController::class,
        ParityController::class,
        TicketApiController::class,
        TicketController::class,
        UiController::class,
    ];

    /**
     * What discovery of domain/ never registers: the framework's default, plus
     * the models, the table descriptors and the seeders (DEMO-001, "Discovery").
     *
     * @var list<string>
     */
    public const array DOMAIN_EXCLUDE = [...ServiceDiscovery::DEFAULT_EXCLUDE, 'Persistence/Model', 'Schema', 'Seed'];

    private function __construct() {}

    /**
     * The builder of the plugin's kernel: the dumped container on a warm boot,
     * else the container built, compiled and dumped now; then the router and
     * its routes handed in.
     */
    public static function build(RouterInterface $router): ContainerInterface
    {
        $cache = new MoodleContainerCache(Kernel::COMPONENT, Environment::getEnvironment(), MoodleContainerCache::debug());
        $container = $cache->load();

        if (!$container instanceof ContainerInterface) {
            $builder = self::definitions(\dirname(__DIR__));
            $builder->compile();
            $cache->dump($builder);
            $container = $builder;
        }

        return self::bindRouter($container, $router);
    }

    /**
     * The definitions before the compile, in the build order of MDL-026.
     *
     * @param string $root the plugin directory, which holds domain/ and src/
     */
    public static function definitions(string $root): ContainerBuilder
    {
        $builder = new ContainerBuilder();
        $builder->setResourceTracking(MoodleContainerCache::debug());

        // 1. What the kernel hands in at boot: the router and its routes.
        $builder->register(RouterInterface::class)->setSynthetic(true)->addTag(HostVisibilityPass::HOST_ENTRY_TAG);
        $builder->register(RouteCollection::class)->setSynthetic(true)->addTag(HostVisibilityPass::HOST_ENTRY_TAG);

        // 2. The framework defaults, the capability map, the Moodle bindings,
        // the plugin's Inertia configuration and the cache area binding.
        $facades = FrameworkDefaults::register($builder, [HelpdeskHookFacade::class], false);
        $builder->register(MoodleCapabilityMap::class, MoodleCapabilityMap::class)
            ->setArguments([Kernel::CAPABILITIES]);
        $bootstrap = new MoodleBootstrap(Kernel::COMPONENT, failureTable: self::FAILURE_TABLE, facadeBase: HelpdeskFacade::class);
        $bootstrap->configure($builder);
        $builder->register(InertiaConfiguration::class, InertiaConfiguration::class)
            ->setFactory([self::class, 'inertia'])
            ->setArguments([new Reference(RouterInterface::class)]);
        $builder->register('cache.app', MoodleMucAdapter::class)
            ->setArguments([Kernel::COMPONENT, self::CACHE_AREA]);
        // The entity sources of the ticket form's pickers, as the standalone
        // shell registers them.
        $builder->register(EntitySourceRegistry::class, EntitySourceRegistry::class)
            ->addMethodCall('register', ['helpdesk_customers', new Reference(CustomerEntitySource::class)])
            ->addMethodCall('register', ['helpdesk_agents', new Reference(AgentEntitySource::class)]);
        // The webhook signer: the framework's HMAC verifier over the clock, as
        // the standalone runtime binds it (the adapter has no other).
        $builder->register(SignatureVerifierInterface::class, HmacSignatureVerifier::class)
            ->setArgument('$clock', new Reference(ClockInterface::class, ContainerBuilder::NULL_ON_INVALID_REFERENCE));
        // The attachment store: the adapter's filesystem under moodledata,
        // in the component's folder, which the web server never serves (DEMO-002).
        $builder->register(FilesystemInterface::class, MoodledataFilesystem::class)
            ->setArguments([Kernel::COMPONENT]);

        // 3. The HTTP kernel and Messenger: the domain's async transport on
        // Moodle's adhoc tasks, failures in the plugin's own table (MDL-027).
        HttpKernelFactory::register($builder);
        MessengerDefinitions::register($builder);
        MessengerConfigurator::configure($builder, new MessengerOptions(
            transports: [
                self::QUEUE => new TransportOptions(dsn: 'moodle-adhoc://' . self::QUEUE, options: ['task' => messenger_adhoc_task::class]),
                MoodleFailureTransport::NAME => new TransportOptions(dsn: 'moodle-failed://default'),
            ],
            failureTransport: MoodleFailureTransport::NAME,
        ));

        // 4. Discovery over domain/ and src/, the two module directories.
        $facades = [
            ...$facades,
            ...ServiceDiscovery::register($builder, $root, ServiceDiscovery::namespaceFromComposer($root, 'domain'), self::DOMAIN_EXCLUDE, sourceDirectory: 'domain'),
            ...ServiceDiscovery::register($builder, $root, ServiceDiscovery::namespaceFromComposer($root), sourceDirectory: 'src'),
        ];

        // 5. The modules: the domain's, then the shell's.
        (new ModuleLoader(self::MODULES))->applyTo($builder);

        // On Moodle the adapter's shared props provider owns `auth`,
        // `navigation`, `theme`, `scope` and `locale`, and a shared prop has one
        // provider: the domain's provider leaves the composition, and the app
        // navigation reaches the adapter through the navigation registry, with
        // the help desk's items for the capabilities the user holds, per page.
        $builder->removeDefinition(HelpdeskSharedPropsProvider::class);
        $builder->register(NavigationRegistryInterface::class, HelpdeskNavigationRegistry::class)
            ->setFactory([MoodleNavigation::class, 'registry'])
            ->setAutowired(true)
            ->setShared(false);

        // 6. The ids code outside the container reads by id: the privacy
        // delegate reads the repository through Kernel::get().
        $builder->register(PrivacyRepositoryInterface::class, HelpdeskPrivacyRepository::class)
            ->setAutowired(true)
            ->addTag(HostVisibilityPass::HOST_ENTRY_TAG);

        // 7. The framework passes, last before the compile. The facade base
        // given to MoodleBootstrap makes the compile refuse a facade on the
        // default slot or on another plugin's slot (MDL-026).
        KernelPasses::register($builder, array_values(array_unique($facades)));

        return $builder;
    }

    /**
     * The modules of a compiled or dumped container, in dependency order.
     *
     * @return list<AbstractModule>
     */
    public static function modules(ContainerInterface $container): array
    {
        $enabled = $container instanceof SymfonyContainerInterface && $container->hasParameter(ModuleLoader::ENABLED_PARAMETER)
            ? $container->getParameter(ModuleLoader::ENABLED_PARAMETER)
            : [];

        return (new ModuleLoader(self::MODULES))->modulesOf(\is_array($enabled) ? array_values($enabled) : []);
    }

    /**
     * The plugin's Inertia configuration (DEMO-001, "One ui build"): the Vite
     * manifest as the bundle path, the router as the URL generator, the
     * plugin's mount id and the first visit inside Moodle's page layout. The
     * asset URLs are built when the page renders, so the dump holds no site URL.
     */
    public static function inertia(RouterInterface $router): InertiaConfiguration
    {
        return new InertiaConfiguration(
            bundlePath: self::manifestPath(),
            urlGenerator: static fn (string $route, array $parameters): string => $router->generateUrl($route, $parameters),
            htmlBootstrap: self::firstVisit(...),
            appId: self::APP_ID,
        );
    }

    /**
     * The first visit: Moodle's header with the manifest's stylesheets in its
     * head, the page as JSON, the mount element, the entry script, and
     * Moodle's footer.
     *
     * @param array<string, mixed> $page
     */
    public static function firstVisit(array $page, string $json, string $attribute = '', ?Request $request = null): Response
    {
        global $PAGE;

        // The page URL Moodle falls back on is the request's own, which a
        // table's state nests two levels deep (tickets[filter][status]); a
        // Moodle URL holds one level, so the page gets its URL with the query
        // flattened into one parameter per value.
        if ($request instanceof Request && !$PAGE->has_set_url()) {
            $PAGE->set_url(self::pageUrl($request));
        }

        $id = htmlspecialchars(self::APP_ID, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        [$script, $styles] = self::entryAssets();

        // The stylesheet goes in the page head, after the theme's, through
        // the page requirements, so it is requested before the header is
        // printed. A <link> in the body would load after Boost and break the
        // fixed position of the ui's toasts.
        foreach ($styles as $style) {
            $PAGE->requires->css(new moodle_url($style));
        }

        // The ui reads the initial page from a JSON <script data-page>;
        // escape `</` so a string value cannot close the tag early.
        $body = '<script type="application/json" data-page="' . $id . '">' . str_replace('</', '<\/', $json) . '</script>'
            . '<div id="' . $id . '" data-middag-helpdesk-app class="middag-root"></div>'
            . ($script === null ? '' : '<script type="module" src="' . htmlspecialchars($script, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"></script>');

        return new Response(OutputSupport::header(true) . $body . OutputSupport::footer(true));
    }

    /**
     * The request's URL as a Moodle URL: the path, and each value of the query
     * as one parameter named by its full key (`tickets[filter][status][0]`).
     */
    private static function pageUrl(Request $request): moodle_url
    {
        $url = new moodle_url($request->getSchemeAndHttpHost() . $request->getBaseUrl() . $request->getPathInfo());

        foreach (explode('&', http_build_query($request->query->all())) as $pair) {
            if ($pair === '') {
                continue;
            }

            [$name, $value] = array_pad(explode('=', $pair, 2), 2, '');
            $url->param(urldecode($name), urldecode($value));
        }

        return $url;
    }

    /**
     * Hand the router and the routes of the domain controllers to the
     * container, cold or warm.
     */
    private static function bindRouter(ContainerInterface $container, RouterInterface $router): ContainerInterface
    {
        if (!$container instanceof SymfonyContainerInterface) {
            throw new UnexpectedValueException('The container of ' . Kernel::COMPONENT . ' cannot take synthetic services.');
        }

        $container->set(RouterInterface::class, $router);

        foreach (self::CONTROLLERS as $controller) {
            $router->scanAnnotations($container, $controller);
        }

        $container->set(RouteCollection::class, $router->getRoutes());

        return $container;
    }

    private static function manifestPath(): string
    {
        return \dirname(__DIR__) . '/' . self::UI_DIRECTORY . '/.vite/manifest.json';
    }

    /**
     * The entry script and its stylesheets from the Vite manifest, as URLs
     * under the plugin directory.
     *
     * @return array{0: null|string, 1: list<string>}
     */
    private static function entryAssets(): array
    {
        $manifest = is_file(self::manifestPath()) ? json_decode((string) file_get_contents(self::manifestPath()), true) : null;

        foreach (\is_array($manifest) ? $manifest : [] as $chunk) {
            if (!\is_array($chunk) || ($chunk['isEntry'] ?? false) !== true || !\is_string($chunk['file'] ?? null)) {
                continue;
            }

            $styles = array_values(array_filter((array) ($chunk['css'] ?? []), \is_string(...)));

            return [self::assetUrl($chunk['file']), array_map(self::assetUrl(...), $styles)];
        }

        return [null, []];
    }

    private static function assetUrl(string $file): string
    {
        return (new moodle_url('/local/middaghelpdesk/' . self::UI_DIRECTORY . '/' . ltrim($file, '/')))->out(false);
    }
}
