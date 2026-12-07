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

use local_helpdeskfixture\app\FixtureController;
use local_helpdeskfixture\app\Kernel;
use Middag\Framework\Http\Security\AccessOutcome;

if (!defined('MOODLE_INTERNAL')) {
    exit;
}

// The help desk's vendor: one autoloader for both plugins on the site.
require_once __DIR__ . '/../middaghelpdesk/vendor/autoload.php';

/**
 * The callback the test reads: the fixture's own gate decides its own action.
 */
function local_helpdeskfixture_decide(): AccessOutcome
{
    return Kernel::decideForAction(FixtureController::class, 'ping');
}
