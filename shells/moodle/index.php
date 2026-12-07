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

/*
 * The one entry script of the help-desk plugin: every route of the domain is
 * a path under it, served by the plugin's own kernel (MDL-023).
 */

use Middag\Demo\Helpdesk\Shell\Moodle\Kernel;

require_once __DIR__ . '/../../config.php';

require_once __DIR__ . '/vendor/autoload.php';

Kernel::handle(Kernel::ENTRY);
