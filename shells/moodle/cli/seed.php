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
 * Creates the E2E users of the help desk on a test site: a supervisor with
 * the manager role at system context (both capabilities), an agent with a
 * test role that holds local/middaghelpdesk:access only, and a plain account
 * with no help-desk capability. It reads the password from DEMO_USER_PASSWORD
 * and holds none. It runs from the working tree only: the plugin zip does
 * not ship it (DEMO-002, rule 10).
 *
 * Usage: DEMO_USER_PASSWORD=... php local/middaghelpdesk/cli/seed.php
 */

define('CLI_SCRIPT', true);

require __DIR__ . '/../../../config.php';

require_once $CFG->dirroot . '/user/lib.php';

/** The test role of the agent: local/middaghelpdesk:access and nothing else. */
const LOCAL_MIDDAGHELPDESK_AGENT_ROLE = 'middaghelpdeskagent';

$password = getenv('DEMO_USER_PASSWORD');

if (!is_string($password) || $password === '') {
    fwrite(STDERR, "Set DEMO_USER_PASSWORD to the password of the E2E users.\n");

    return;
}

$system = context_system::instance();

$roleid = (int) $DB->get_field('role', 'id', ['shortname' => LOCAL_MIDDAGHELPDESK_AGENT_ROLE]);

if ($roleid === 0) {
    $roleid = (int) create_role('Help desk agent (test)', LOCAL_MIDDAGHELPDESK_AGENT_ROLE, 'Holds local/middaghelpdesk:access only. Created by the E2E seed.');
}

assign_capability('local/middaghelpdesk:access', CAP_ALLOW, $roleid, $system->id, true);

$managerid = (int) $DB->get_field('role', 'id', ['shortname' => 'manager'], MUST_EXIST);

$users = [
    'helpdesksupervisor' => ['Help desk', 'Supervisor', 'demo@middag.io', $managerid],
    'helpdeskagent' => ['Help desk', 'Agent', 'agent@middag.io', $roleid],
    'helpdeskplain' => ['Help desk', 'Plain', 'plain@middag.io', null],
];

foreach ($users as $username => [$firstname, $lastname, $email, $role]) {
    $userid = (int) $DB->get_field('user', 'id', ['username' => $username, 'mnethostid' => $CFG->mnet_localhost_id]);

    if ($userid === 0) {
        $userid = (int) user_create_user([
            'username' => $username,
            'password' => $password,
            'firstname' => $firstname,
            'lastname' => $lastname,
            'email' => $email,
            'auth' => 'manual',
            'confirmed' => 1,
            'mnethostid' => $CFG->mnet_localhost_id,
        ]);
    }

    if ($role !== null) {
        role_assign($role, $userid, $system->id);
    }

    fwrite(STDOUT, $username . ' (' . $userid . ")\n");
}
