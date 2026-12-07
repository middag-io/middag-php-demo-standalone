<?php

// SPDX-License-Identifier: GPL-2.0-or-later
// SPDX-FileCopyrightText: 2026 MIDDAG

declare(strict_types=1);

use Middag\Demo\Helpdesk\Shell\WordPress\Kernel;

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

require_once __DIR__ . '/vendor/autoload.php';

// The adapter's cleanup, then the plugin's tables, role and capabilities
// (Kernel::onUninstall()), on every site of the network (WP-011).
Kernel::uninstall();
