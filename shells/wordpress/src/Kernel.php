<?php

// SPDX-License-Identifier: GPL-2.0-or-later
// SPDX-FileCopyrightText: 2026 MIDDAG

declare(strict_types=1);

/**
 * middag-io/demo-helpdesk-wordpress — the MIDDAG help desk as a WordPress plugin.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     GPL-2.0-or-later
 */

namespace Middag\Demo\Helpdesk\Shell\WordPress;

use Middag\Demo\Helpdesk\Form\AgentEntitySource;
use Middag\Demo\Helpdesk\Form\CustomerEntitySource;
use Middag\Demo\Helpdesk\Http\AgentController;
use Middag\Demo\Helpdesk\Http\AttachmentController;
use Middag\Demo\Helpdesk\Http\CustomerController;
use Middag\Demo\Helpdesk\Http\DashboardController;
use Middag\Demo\Helpdesk\Http\HelpController;
use Middag\Demo\Helpdesk\Http\ParityController;
use Middag\Demo\Helpdesk\Http\TicketApiController;
use Middag\Demo\Helpdesk\Http\TicketController;
use Middag\Demo\Helpdesk\Http\UiController;
use Middag\Demo\Helpdesk\Persistence\Model\HelpdeskModel;
use Middag\Demo\Helpdesk\Schedule\SweepSlaCommand;
use Middag\Demo\Helpdesk\Schema\AgentsTable;
use Middag\Demo\Helpdesk\Schema\AttachmentsTable;
use Middag\Demo\Helpdesk\Schema\CommentsTable;
use Middag\Demo\Helpdesk\Schema\CustomersTable;
use Middag\Demo\Helpdesk\Schema\SlaPoliciesTable;
use Middag\Demo\Helpdesk\Schema\TagsTable;
use Middag\Demo\Helpdesk\Schema\TicketsTable;
use Middag\Demo\Helpdesk\Schema\TicketTagsTable;
use Middag\Demo\Helpdesk\Security\AccessCapability;
use Middag\Demo\Helpdesk\Security\SuperviseCapability;
use Middag\Demo\Helpdesk\Shell\WordPress\Facade\HelpdeskFacade;
use Middag\Demo\Helpdesk\Shell\WordPress\Facade\HelpdeskHookFacade;
use Middag\Demo\Helpdesk\Shell\WordPress\Lifecycle\HelpdeskUninstall;
use Middag\Demo\Helpdesk\Shell\WordPress\Privacy\HelpdeskPersonalData;
use Middag\Demo\Helpdesk\Shell\WordPress\Routing\AdminUrlGenerator;
use Middag\Demo\Helpdesk\Shell\WordPress\Security\RoleInstaller;
use Middag\Framework\Bus\DependencyInjection\MessengerOptions;
use Middag\Framework\Bus\DependencyInjection\TransportOptions;
use Middag\Framework\Form\EntitySourceRegistry;
use Middag\Framework\Http\Inertia\InertiaConfiguration;
use Middag\Framework\Kernel\ServiceDiscovery;
use Middag\Framework\Security\Contract\SignatureVerifierInterface;
use Middag\Framework\Security\HmacSignatureVerifier;
use Middag\WordPress\Admin\AdminRouteRegistrar;
use Middag\WordPress\Admin\MenuPage;
use Middag\WordPress\Bus\ActionSchedulerRequirement;
use Middag\WordPress\Bus\MessengerCommandRegistrar;
use Middag\WordPress\Bus\MessengerConsole;
use Middag\WordPress\Filesystem\WpPrivateFilesystem;
use Middag\WordPress\Http\Routing\PublicRouteRegistrar;
use Middag\WordPress\Http\Routing\RestRouteAttributeRegistrar;
use Middag\WordPress\Http\Routing\WpRouter;
use Middag\WordPress\Privacy\PrivacyRegistrar;
use Middag\WordPress\Runtime\WpBootstrap;
use Middag\WordPress\Runtime\WpKernel;
use Middag\WordPress\Runtime\WpPluginOptions;
use Middag\WordPress\Runtime\WpPrivateDirectory;
use Middag\WordPress\Security\WpCapabilityMap;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Exclude;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The help-desk plugin's kernel on WordPress (WP-011). The main file, the
 * uninstall file and every hook of the plugin call a static method of this
 * class, and the adapter's base kernel keeps one instance per plugin class,
 * so a hook of the help desk never reads the kernel of another plugin.
 */
#[Exclude]
final class Kernel extends WpKernel
{
    /** The plugin slug and text domain; the admin page slug and the REST namespace start with it. */
    public const string COMPONENT = 'middag-helpdesk';

    /** The prefix of the plugin's tables after the site prefix. */
    public const string TABLE_PREFIX = 'middag_helpdesk_';

    /** The schema version of the plugin's tables; raise it with every schema change. */
    public const int SCHEMA_VERSION = 1;

    /** The path of the one front route, the public help page, under the site. */
    public const string FRONT_BASE = '/middag-helpdesk';

    /** The asynchronous transport of the domain, on Action Scheduler (WP-010). */
    public const string QUEUE = 'async';

    /** The failure transport, over the plugin's failure table (WP-010). */
    public const string FAILED = 'failed';

    /**
     * The capability map (DEMO-002, rule 8): each definition of domain/Security
     * onto the plugin's own WordPress capability, a bijection onto what
     * RoleInstaller grants.
     *
     * @var array<string, string>
     */
    public const array CAPABILITIES = [
        AccessCapability::KEY => 'middag_helpdesk_access',
        SuperviseCapability::KEY => 'middag_helpdesk_supervise',
    ];

    /**
     * The controllers of domain/Http served in wp-admin, behind the plugin's
     * page. The help page is the one front route.
     *
     * @var list<class-string>
     */
    public const array ADMIN_CONTROLLERS = [
        AgentController::class,
        AttachmentController::class,
        CustomerController::class,
        DashboardController::class,
        ParityController::class,
        TicketApiController::class,
        TicketController::class,
        UiController::class,
    ];

    /**
     * The controllers of domain/Http also served over the REST API, under
     * `middag-helpdesk/v1` (WP-008, rules 16 to 19).
     *
     * @var list<class-string>
     */
    public const array REST_CONTROLLERS = [TicketApiController::class];

    /**
     * The `#[Table]` descriptors of domain/Schema, installed by the adapter's
     * schema step (WP-012).
     *
     * @var list<class-string>
     */
    public const array SCHEMA = [
        AgentsTable::class,
        AttachmentsTable::class,
        CommentsTable::class,
        CustomersTable::class,
        SlaPoliciesTable::class,
        TagsTable::class,
        TicketsTable::class,
        TicketTagsTable::class,
    ];

    /**
     * What discovery of domain/ never registers: the framework's default, plus
     * the models, the table descriptors and the seeders (DEMO-001, "Discovery").
     *
     * @var list<string>
     */
    public const array DOMAIN_EXCLUDE = [...ServiceDiscovery::DEFAULT_EXCLUDE, 'Persistence/Model', 'Schema', 'Seed'];

    /** The mount id of the ui build: the one the adapter derives from the component (WP-011). */
    public const string APP_ID = self::COMPONENT . '-app';

    /** The ui build under the plugin directory, read through its Vite manifest. */
    public const string UI_DIRECTORY = 'ui/dist';

    /**
     * The main file of the plugin.
     */
    public static function pluginFile(): string
    {
        return __DIR__ . '/../' . self::COMPONENT . '.php';
    }

    /**
     * The activation hook of the main file: the recurring commands need
     * Action Scheduler (SweepSlaCommand has a cron expression, WP-010, rule
     * 30), so activation stops with the adapter's message when it is not
     * loaded, before the adapter's activation creates the tables or schedules
     * anything; then the adapter's activation, on each site WordPress
     * activates the plugin on (WP-011).
     */
    public static function activatePlugin(bool $networkWide = false): void
    {
        ActionSchedulerRequirement::assert(SweepSlaCommand::class);

        self::activate($networkWide);
    }

    /**
     * The protected store of this plugin, as the adapter binds it, for the
     * steps that run with plain objects (uninstall).
     */
    public static function privateStore(): WpPrivateFilesystem
    {
        $options = self::plugin();

        return new WpPrivateFilesystem(WpPrivateDirectory::pluginSlug($options->pluginFile), $options->privateDirectory, \dirname($options->pluginFile));
    }

    protected static function plugin(): WpPluginOptions
    {
        return new WpPluginOptions(
            pluginFile: self::pluginFile(),
            componentName: self::COMPONENT,
            tablePrefix: self::TABLE_PREFIX,
            schemaVersion: self::SCHEMA_VERSION,
            capabilities: new WpCapabilityMap(self::CAPABILITIES, RoleInstaller::registrar()->declared()),
            failureTable: true,
        );
    }

    /**
     * The services the plugin's hooks read by id: the personal data provider
     * that the privacy hook hands to the adapter's registrar.
     *
     * @return list<string>
     */
    protected static function hostEntries(): array
    {
        return [HelpdeskPersonalData::class];
    }

    protected static function facadeBase(): string
    {
        return HelpdeskFacade::class;
    }

    protected static function hookFacade(): string
    {
        return HelpdeskHookFacade::class;
    }

    protected static function modelBase(): string
    {
        return HelpdeskModel::class;
    }

    protected static function messengerOptions(): MessengerOptions
    {
        return new MessengerOptions(
            transports: [
                self::QUEUE => new TransportOptions('wp-action-scheduler://default'),
                self::FAILED => new TransportOptions('wp-failure://default?table=' . self::TABLE_PREFIX . 'messenger_failures'),
            ],
            failureTransport: self::FAILED,
        );
    }

    /**
     * The two module roots: domain/ (the domain's module, its classes minus
     * the non-services) and src/ (this shell's module).
     */
    protected static function moduleDirectories(): array
    {
        $root = \dirname(__DIR__);

        return [
            [$root, 'Middag\Demo\Helpdesk\\', 'exclude' => self::DOMAIN_EXCLUDE, 'sourceDirectory' => 'domain'],
            [$root, 'Middag\Demo\Helpdesk\Shell\WordPress\\'],
        ];
    }

    protected static function schemaClasses(): array
    {
        return self::SCHEMA;
    }

    /**
     * The plugin's explicit definitions; they win over discovery and over the
     * adapter's defaults.
     */
    protected static function services(ContainerBuilder $builder): void
    {
        // The plugin's Inertia configuration, the adapter's hand-over point
        // (WP-011, "Inertia has one writer"): the ui build of this plugin,
        // mounted under its id, built at run time so the dump holds no URL.
        $builder->register(InertiaConfiguration::class, InertiaConfiguration::class)
            ->setFactory([InertiaPage::class, 'configuration'])
            ->setArguments([new Reference(UrlGeneratorInterface::class)]);

        // The router holds the routes as Symfony paths; the admin page carries
        // a path in its `route` argument, and the plugin composes that URL
        // (WpRouter: "the consumer builds that URL").
        $builder->register(UrlGeneratorInterface::class, AdminUrlGenerator::class)
            ->setArguments([new Reference(WpRouter::class)]);

        // The entity sources of the ticket form's pickers, as the other shells
        // register them.
        $builder->register(EntitySourceRegistry::class, EntitySourceRegistry::class)
            ->addMethodCall('register', ['helpdesk_customers', new Reference(CustomerEntitySource::class)])
            ->addMethodCall('register', ['helpdesk_agents', new Reference(AgentEntitySource::class)]);

        // The webhook signer: the framework's HMAC verifier over the clock, as
        // the other shells bind it (the adapter has no other).
        $builder->register(SignatureVerifierInterface::class, HmacSignatureVerifier::class)
            ->setArgument('$clock', new Reference(ClockInterface::class, ContainerBuilder::NULL_ON_INVALID_REFERENCE));

        // The personal data provider of WordPress's privacy tools, over the
        // domain's repositories and the protected store.
        $builder->register(HelpdeskPersonalData::class, HelpdeskPersonalData::class)->setAutowired(true);

        // The REST controllers (WP-008, rule 19): a controller of the kernel
        // tagged for the attribute registrar.
        foreach (self::REST_CONTROLLERS as $controller) {
            $builder->getDefinition($controller)->addTag(WpBootstrap::REST_CONTROLLER_TAG);
        }
    }

    /**
     * Activation, on each site, after the adapter's schema step: the plugin's
     * role and capabilities. It is idempotent, so a second run (an activation
     * that the adapter runs in more than one pass) changes nothing: add_role()
     * leaves an existing role as it is and a granted capability stays granted.
     */
    protected static function onActivate(): void
    {
        RoleInstaller::install();
    }

    /**
     * Uninstall, on each site, after the library's cleanup (WP-011): the
     * plugin's tables, its session rows, its role and its capabilities. Every step works on
     * plain objects, so it reaches every site of a network, which a
     * container-bound uninstall entry (booted on one site) would not.
     */
    protected static function onUninstall(): void
    {
        HelpdeskUninstall::deleteFiles();
        HelpdeskUninstall::dropTables();
        HelpdeskUninstall::dropSessions();
        RoleInstaller::uninstall();
    }

    protected function wire(): void
    {
        // The routes of the domain, read from the controllers once per
        // request before any surface reads them, so the admin entry, the
        // access report and the URL generator see them everywhere.
        $this->on('init', static function (): void {
            $router = self::get(WpRouter::class);

            if ($router instanceof WpRouter) {
                foreach (self::ADMIN_CONTROLLERS as $controller) {
                    $router->scanAnnotations(self::container(), $controller);
                }
            }
        }, 0);

        $this->on('init', static function (): void {
            // The plugin's language files (DEMO-001, "Translations").
            load_plugin_textdomain(self::COMPONENT, false, \dirname(plugin_basename(self::pluginFile())) . '/languages');

            // The public help page, the one front route.
            $front = self::get(PublicRouteRegistrar::class);

            if ($front instanceof PublicRouteRegistrar) {
                $front->addRoute('help.index', self::FRONT_BASE . '/help', HelpController::class, 'index', [], ['GET']);
                $front->register();
            }
        }, 5);

        $this->on('rest_api_init', static function (): void {
            $rest = self::get(RestRouteAttributeRegistrar::class);

            if ($rest instanceof RestRouteAttributeRegistrar) {
                foreach (self::REST_CONTROLLERS as $controller) {
                    $rest->addController($controller);
                }

                $rest->register();
            }
        });

        $this->on('admin_menu', static function (): void {
            $admin = self::get(AdminRouteRegistrar::class);

            if ($admin instanceof AdminRouteRegistrar) {
                $admin->register(new MenuPage('Help desk', 'Help desk', AccessCapability::KEY, 'dashicons-sos'), []);
            }
        });

        // The ui stylesheet in the admin head of the plugin's screens, after
        // the core admin CSS; never a <link> in the page body.
        $this->on('admin_enqueue_scripts', static function (string $hookSuffix): void {
            $admin = self::get(AdminRouteRegistrar::class);

            if ($admin instanceof AdminRouteRegistrar && \in_array($hookSuffix, $admin->pageHookSuffixes(), true)) {
                InertiaPage::enqueueStyles();
            }
        });

        // The admin and front entries (WP-007): the kernel's gate decides.
        $this->on('admin_init', static fn () => self::handle());
        $this->on('template_redirect', static fn () => self::handle());

        // The help desk's exporter and eraser in WordPress's personal data
        // tools, through the adapter's registrar, which asks the gate before
        // each call (WP-008, rule 24). The registrar takes the provider as an
        // object, so its two collectors run inside WordPress's own filters and
        // the provider is built only when WordPress asks for them.
        $this->on('wp_privacy_personal_data_exporters', static fn (array $exporters): array => self::privacy()?->collectExporters($exporters) ?? $exporters);
        $this->on('wp_privacy_personal_data_erasers', static fn (array $erasers): array => self::privacy()?->collectErasers($erasers) ?? $erasers);

        // The operator commands, under WP-CLI only: `wp middag-helpdesk failed
        // ...` and `wp middag-helpdesk recurring run <command>` (WP-010, rule 20).
        $this->on('init', static function (): void {
            $console = self::get(MessengerConsole::class);

            if ($console instanceof MessengerConsole) {
                (new MessengerCommandRegistrar($console, self::COMPONENT))->register();
            }
        });
    }

    /**
     * The adapter's privacy registrar with the help desk's provider, built on
     * the first privacy filter of the request; null when the plugin did not boot.
     */
    private static function privacy(): ?PrivacyRegistrar
    {
        static $registrar = null;

        if ($registrar instanceof PrivacyRegistrar) {
            return $registrar;
        }

        $privacy = self::get(PrivacyRegistrar::class);
        $provider = self::get(HelpdeskPersonalData::class);

        if (!$privacy instanceof PrivacyRegistrar || !$provider instanceof HelpdeskPersonalData) {
            return null;
        }

        $privacy->addProvider($provider);

        return $registrar = $privacy;
    }
}
