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
 * The plugin's two capabilities, one for each definition of domain/Security,
 * with the default grants of DEMO-002 ("Default grants"): the manager
 * archetype only, at system context. Kernel::CAPABILITIES maps the domain keys
 * onto these names.
 */

defined('MOODLE_INTERNAL') || die();

$capabilities = [
    // helpdesk:access, works the help desk: it sends mail and webhooks and accepts uploads.
    'local/middaghelpdesk:access' => [
        'captype' => 'write',
        'contextlevel' => CONTEXT_SYSTEM,
        'riskbitmask' => RISK_PERSONAL | RISK_SPAM,
        'archetypes' => [
            'manager' => CAP_ALLOW,
        ],
    ],
    // helpdesk:supervise, the agent panel and the parity page.
    'local/middaghelpdesk:supervise' => [
        'captype' => 'write',
        'contextlevel' => CONTEXT_SYSTEM,
        'riskbitmask' => RISK_PERSONAL,
        'archetypes' => [
            'manager' => CAP_ALLOW,
        ],
    ],
];
