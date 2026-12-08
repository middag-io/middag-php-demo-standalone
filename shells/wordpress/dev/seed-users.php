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

if (!defined('ABSPATH')) {
    exit;
}

$password = getenv('DEMO_USER_PASSWORD');

if (!is_string($password) || $password === '') {
    fwrite(STDERR, "Set DEMO_USER_PASSWORD.\n");

    exit(1);
}

$users = [
    ['helpdesksupervisor', 'demo@example.com', 'administrator'],
    ['helpdeskagent', 'agent@example.com', 'middag_helpdesk_agent'],
    ['helpdeskplain', 'plain@example.com', 'subscriber'],
];

foreach ($users as [$login, $email, $role]) {
    if (get_user_by('email', $email) !== false) {
        continue;
    }

    $id = wp_insert_user(['user_login' => $login, 'user_email' => $email, 'user_pass' => $password, 'role' => $role, 'display_name' => ucfirst(substr($login, 8))]);

    if (!is_int($id)) {
        fwrite(STDERR, 'Cannot create ' . $login . ".\n");

        exit(1);
    }
}

fwrite(STDOUT, "help-desk: E2E users ready\n");
