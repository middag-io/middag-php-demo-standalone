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

use Middag\Framework\Kernel\Facade\AbstractFacade;
use Symfony\Component\DependencyInjection\Attribute\Exclude;

/**
 * The facade base of the help-desk plugin on WordPress: its own slot, never
 * the default one (FW-016, FW-022). The domain uses no facade; the base holds
 * the plugin's slot.
 */
#[Exclude]
abstract class HelpdeskFacade extends AbstractFacade
{
    protected static function facadeSlot(): string
    {
        return self::class;
    }
}
