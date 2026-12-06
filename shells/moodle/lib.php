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
 * The plugin's library file. It registers the Composer autoloader of the
 * plugin, which boots nothing, and declares the two callbacks of DEMO-002
 * ("Moodle host callbacks"). It declares no pluginfile callback: attachments
 * are served by the domain download route only.
 */

use Middag\Demo\Helpdesk\Http\TicketController;
use Middag\Demo\Helpdesk\Shell\Moodle\Kernel;
use Middag\Framework\Http\Security\AccessOutcome;
use Middag\Moodle\Runtime\HostCallback;
use Middag\Moodle\Runtime\MoodleLibraryVersionCheck;

defined('MOODLE_INTERNAL') || die();

require_once __DIR__ . '/vendor/autoload.php';

/**
 * Adds the ticket list to the site navigation for a user the gate grants the
 * ticket list action. A failed boot leaves the navigation as it is and logs
 * one critical line (MDL-026, "Two products in one process", rule 4).
 */
function local_middaghelpdesk_extend_navigation(global_navigation $navigation): void
{
    HostCallback::forInterfaceCallback(static function () use ($navigation): void {
        if (Kernel::decideForAction(TicketController::class, 'index') !== AccessOutcome::Granted) {
            return;
        }

        $navigation->add(
            get_string('navigation_tickets', 'local_middaghelpdesk'),
            new moodle_url(Kernel::ENTRY . '/tickets'),
            navigation_node::TYPE_CUSTOM,
            null,
            'local_middaghelpdesk_tickets',
        );
    });
}

/**
 * The status check of the plugin's library versions, shown in Moodle's
 * status report. It boots no kernel and returns no domain data.
 *
 * @return list<MoodleLibraryVersionCheck>
 */
function local_middaghelpdesk_status_checks(): array
{
    return [new MoodleLibraryVersionCheck(Kernel::class)];
}
