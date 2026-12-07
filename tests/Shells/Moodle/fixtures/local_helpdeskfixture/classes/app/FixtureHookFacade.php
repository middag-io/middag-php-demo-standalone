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

namespace local_helpdeskfixture\app;

use Middag\Framework\Kernel\Facade\HookFacade;

/**
 * The fixture's hook facade, on its own slot.
 */
final class FixtureHookFacade extends HookFacade
{
    protected static function facadeSlot(): string
    {
        return FixtureFacade::class;
    }
}
