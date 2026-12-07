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
 * The fixture's entry script: the help desk's E2E site serves it beside the
 * help desk, so a spec can post to both plugins in one browser session.
 */

use local_helpdeskfixture\app\Kernel;

require_once __DIR__ . '/../../config.php';

require_once __DIR__ . '/lib.php';

Kernel::handle(Kernel::ENTRY);
