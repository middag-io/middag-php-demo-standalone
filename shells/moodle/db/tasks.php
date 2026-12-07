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
 * The scheduled-task rows of the plugin: one per recurring command of the
 * domain, read from its #[RecurringCommand] by the adapter's projection,
 * with no container and no kernel (MDL-027, item 20).
 */

use local_middaghelpdesk\task\remind_stale_tickets_task;
use local_middaghelpdesk\task\sweep_sla_task;
use Middag\Moodle\Bus\ScheduledTaskProjection;

defined('MOODLE_INTERNAL') || die();

require_once __DIR__ . '/../vendor/autoload.php';

$tasks = [
    ScheduledTaskProjection::row(sweep_sla_task::class),
    ScheduledTaskProjection::row(remind_stale_tickets_task::class),
];
