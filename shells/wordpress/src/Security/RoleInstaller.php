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

namespace Middag\Demo\Helpdesk\Shell\WordPress\Security;

use Middag\Demo\Helpdesk\Shell\WordPress\Kernel;
use Middag\WordPress\Security\CapabilityRegistrar;
use Symfony\Component\DependencyInjection\Attribute\Exclude;

/**
 * The plugin's role and capability grants (DEMO-002, "Default grants").
 * WordPress keeps capabilities on roles in the database, so they are written
 * on activation and removed on uninstall, through the adapter's
 * CapabilityRegistrar; registrar() gives the capability map its own list
 * (WP-008, rule 8). Nothing here reads a request.
 */
#[Exclude]
final class RoleInstaller
{
    /** The plugin's role: a help-desk agent who reads wp-admin and works tickets. */
    public const string AGENT_ROLE = 'middag_helpdesk_agent';

    private function __construct() {}

    /**
     * The grants: the administrator holds both capabilities, the plugin's
     * agent role the access capability only.
     */
    public static function registrar(): CapabilityRegistrar
    {
        return new CapabilityRegistrar([
            'administrator' => array_values(Kernel::CAPABILITIES),
            self::AGENT_ROLE => [Kernel::CAPABILITIES['helpdesk:access']],
        ]);
    }

    /**
     * Activation: the agent role (with the core `read` capability, so its
     * users reach wp-admin), then the grants. Running it again changes
     * nothing: add_role() keeps an existing role and add_cap() an existing grant.
     */
    public static function install(): void
    {
        add_role(self::AGENT_ROLE, 'Help-desk agent', ['read' => true]);

        self::registrar()->register();
    }

    /**
     * Uninstall: the grants revoked, then the role removed.
     */
    public static function uninstall(): void
    {
        self::registrar()->unregister();

        remove_role(self::AGENT_ROLE);
    }
}
