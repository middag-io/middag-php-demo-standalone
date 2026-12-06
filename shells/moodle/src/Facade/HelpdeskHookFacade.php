<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 MIDDAG

declare(strict_types=1);

namespace Middag\Demo\Helpdesk\Shell\Moodle\Facade;

use Middag\Framework\Kernel\Facade\HookFacade;

/**
 * The hook facade of the help-desk product, in the product's slot: a
 * HookFacade on the default slot is refused at the first boot (FW-016, FW-022).
 */
final class HelpdeskHookFacade extends HookFacade
{
    protected static function facadeSlot(): string
    {
        return HelpdeskFacade::class;
    }
}
