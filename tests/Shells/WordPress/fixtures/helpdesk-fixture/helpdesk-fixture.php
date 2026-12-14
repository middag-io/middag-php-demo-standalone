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

/*
 * Plugin Name: MIDDAG Help Desk Fixture
 * Description: A second framework-based plugin for the help desk's tests: its own kernel, slots, gate and capability map on the site of the help desk. Never shipped.
 * Version: 0.1.0
 * Requires at least: 7.0
 * Requires PHP: 8.3
 * Author: MIDDAG
 *
 * The fixture's main file. It loads the libraries from the help desk's
 * installed build (middag-helpdesk/vendor), as the Moodle fixture does, and
 * its own classes from src/. The site of the WordPress E2E jobs activates it
 * beside the help desk (.github/scripts/wordpress-e2e-site.sh), and
 * TwoPluginsOneSiteTest reads both.
 */

use HelpdeskFixture\Kernel;

if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/../middag-helpdesk/vendor/autoload.php';

spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'HelpdeskFixture\\')) {
        $file = __DIR__ . '/src/' . str_replace('\\', '/', substr($class, \strlen('HelpdeskFixture\\'))) . '.php';

        if (is_file($file)) {
            require_once $file;
        }
    }
});

add_action('plugins_loaded', [Kernel::class, 'init']);
register_activation_hook(__FILE__, [Kernel::class, 'activate']);
register_deactivation_hook(__FILE__, [Kernel::class, 'deactivate']);
