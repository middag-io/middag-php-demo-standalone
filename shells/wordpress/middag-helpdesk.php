<?php

/**
 * Plugin Name: MIDDAG Help Desk
 * Plugin URI: https://github.com/middag-io/middag-php-demo-standalone
 * Description: The MIDDAG help-desk demo as a WordPress plugin: the host-free help desk of the demo, run by middag-io/wordpress.
 * Version: 0.5.0
 * Requires at least: 7.0
 * Requires PHP: 8.3
 * Author: MIDDAG
 * Author URI: https://middag.io
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: middag-helpdesk
 * Domain Path: /languages
 * SPDX-License-Identifier: GPL-2.0-or-later
 * SPDX-FileCopyrightText: 2026 MIDDAG
 */

declare(strict_types=1);

/**
 * middag-io/demo-helpdesk-wordpress — the MIDDAG help desk as a WordPress plugin.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     GPL-2.0-or-later
 */

use Middag\Demo\Helpdesk\Shell\WordPress\Kernel;

if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/vendor/autoload.php';

// The adapter's boot (WP-011): the kernel boots once on plugins_loaded, and
// WordPress calls its lifecycle on activation and deactivation. Activation
// first checks that Action Scheduler is loaded (Kernel::activatePlugin()).
add_action('plugins_loaded', [Kernel::class, 'init']);
register_activation_hook(__FILE__, [Kernel::class, 'activatePlugin']);
register_deactivation_hook(__FILE__, [Kernel::class, 'deactivate']);
