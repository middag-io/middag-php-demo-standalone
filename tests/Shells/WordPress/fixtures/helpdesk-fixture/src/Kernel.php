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

namespace HelpdeskFixture;

use Middag\Framework\Bus\DependencyInjection\MessengerOptions;
use Middag\WordPress\Admin\AdminRouteRegistrar;
use Middag\WordPress\Admin\MenuPage;
use Middag\WordPress\Http\Routing\WpRouter;
use Middag\WordPress\Runtime\WpKernel;
use Middag\WordPress\Runtime\WpPluginOptions;
use Middag\WordPress\Security\CapabilityRegistrar;
use Middag\WordPress\Security\WpCapabilityMap;
use Symfony\Component\DependencyInjection\Attribute\Exclude;

/**
 * The fixture's kernel: its own component, facade and Model slots, capability
 * map and gate, on the libraries of the help desk's build. One admin page,
 * no table, no queue.
 */
#[Exclude]
final class Kernel extends WpKernel
{
    public const string COMPONENT = 'helpdesk-fixture';

    /** The fixture's capability map: its one key onto its own capability. */
    public const array CAPABILITIES = [ViewCapability::KEY => 'helpdesk_fixture_view'];

    /**
     * The administrator holds the fixture's capability, as the help desk's
     * RoleInstaller grants its own.
     */
    public static function registrar(): CapabilityRegistrar
    {
        return new CapabilityRegistrar(['administrator' => array_values(self::CAPABILITIES)]);
    }

    protected static function plugin(): WpPluginOptions
    {
        $file = __DIR__ . '/../' . self::COMPONENT . '.php';

        return new WpPluginOptions(
            pluginFile: $file,
            componentName: self::COMPONENT,
            tablePrefix: 'helpdesk_fixture_',
            capabilities: new WpCapabilityMap(self::CAPABILITIES, self::registrar()->declared()),
            vendorDirectory: \dirname($file, 2) . '/middag-helpdesk/vendor',
        );
    }

    protected static function facadeBase(): string
    {
        return FixtureFacade::class;
    }

    protected static function hookFacade(): string
    {
        return FixtureHookFacade::class;
    }

    protected static function modelBase(): string
    {
        return FixtureModel::class;
    }

    protected static function messengerOptions(): MessengerOptions
    {
        return new MessengerOptions();
    }

    protected static function moduleDirectories(): array
    {
        return [[\dirname(__DIR__), 'HelpdeskFixture\\']];
    }

    protected static function onActivate(): void
    {
        self::registrar()->register();
    }

    protected static function onUninstall(): void
    {
        self::registrar()->unregister();
    }

    protected function wire(): void
    {
        $this->on('init', static function (): void {
            $router = self::get(WpRouter::class);

            if ($router instanceof WpRouter) {
                $router->scanAnnotations(self::container(), FixtureController::class);
            }
        }, 0);

        $this->on('admin_menu', static function (): void {
            $admin = self::get(AdminRouteRegistrar::class);

            if ($admin instanceof AdminRouteRegistrar) {
                $admin->register(new MenuPage('Help desk fixture', 'Help desk fixture', ViewCapability::KEY), []);
            }
        });

        $this->on('admin_init', static fn () => self::handle());
    }
}
