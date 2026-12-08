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

namespace Middag\Demo\Helpdesk\Shell\WordPress\Facade;

use Middag\Framework\Kernel\Facade\HookFacade;

/**
 * The hook facade of the help-desk plugin, in the plugin's slot: a HookFacade
 * on the default slot is refused at the first boot (FW-016, FW-022).
 */
final class HelpdeskHookFacade extends HookFacade
{
    protected static function facadeSlot(): string
    {
        return HelpdeskFacade::class;
    }
}
