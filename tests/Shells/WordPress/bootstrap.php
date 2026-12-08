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
 * Bootstrap of the WordPress shell's tests: a WordPress site whose active
 * plugins are Action Scheduler and the installed build of middag-helpdesk
 * (bin/build-target wordpress), loaded through wp-load.php, so the plugin
 * boots on plugins_loaded as on any request. WORDPRESS_DIR is the site;
 * WORDPRESS_URL, when the site is also served, is its home URL.
 */

$wordpress = getenv('WORDPRESS_DIR');

if (!is_string($wordpress) || !is_file($wordpress . '/wp-load.php')) {
    fwrite(STDERR, "Set WORDPRESS_DIR to the root of a WordPress site with the plugin installed and active.\n");

    exit(1);
}

if (!is_file($wordpress . '/wp-content/plugins/middag-helpdesk/vendor/autoload.php')) {
    fwrite(STDERR, $wordpress . " has no installed build of the plugin (bin/build-target wordpress).\n");

    exit(1);
}

$_SERVER['HTTP_HOST'] ??= (string) parse_url((string) (getenv('WORDPRESS_URL') ?: 'http://127.0.0.1'), PHP_URL_HOST);
$_SERVER['REQUEST_METHOD'] ??= 'GET';
$_SERVER['REQUEST_URI'] ??= '/';

require $wordpress . '/wp-load.php';

if (!in_array('middag-helpdesk/middag-helpdesk.php', (array) get_option('active_plugins'), true)) {
    fwrite(STDERR, 'The plugin middag-helpdesk is not active on ' . $wordpress . ".\n");

    exit(1);
}
