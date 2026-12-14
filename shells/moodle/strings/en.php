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
 * The host strings of the plugin that are not ids of the domain catalogue:
 * the plugin name, the capability names, the cache area, the navigation
 * node, the task names and the privacy metadata. bin/build-target writes them,
 * with the catalogue of domain/translations, into the generated
 * lang/en/local_middaghelpdesk.php (DEMO-001, "Translations").
 */

return [
    'pluginname' => 'Help desk',
    'middaghelpdesk:access' => 'Work the help desk (tickets, customers, attachments, the dashboard and the API)',
    'middaghelpdesk:supervise' => 'Supervise the help desk (the agent panel and the parity page)',
    'cachedef_app' => 'Help desk application cache',
    'navigation_tickets' => 'Help desk tickets',
    'task_sweep_sla' => 'Sweep the help desk SLA breaches',
    'task_remind_stale_tickets' => 'Remind about stale help desk tickets',
    'privacy:metadata:attachments' => 'The files a user uploaded to a ticket.',
    'privacy:metadata:attachments:user_id' => 'The id of the user who uploaded the file.',
    'privacy:metadata:attachments:ticket_id' => 'The ticket the file belongs to.',
    'privacy:metadata:attachments:name' => 'The name of the uploaded file.',
    'privacy:metadata:attachments:type' => 'The media type of the uploaded file.',
    'privacy:metadata:attachments:size' => 'The size of the uploaded file.',
    'privacy:metadata:attachments:created_at' => 'The time the file was uploaded.',
    'privacy:metadata:tickets' => 'The support tickets, each opened for a customer. A summary file of each ticket in the site data folder quotes its subject.',
    'privacy:metadata:helpdesk_mail' => 'The help desk mailbox, which receives a mail for each new ticket.',
    'privacy:metadata:helpdesk_mail:subject' => 'The subject of the new ticket.',
    'privacy:metadata:helpdesk_mail:priority' => 'The priority of the new ticket.',
    'privacy:metadata:tickets:user_id' => 'The id of the user who opened the ticket.',
    'privacy:metadata:tickets:assignee_user_id' => 'The id of the user of the agent assigned to the ticket, at the time of the assignment.',
    'privacy:metadata:tickets:tags' => 'The tags typed on the ticket.',
    'privacy:metadata:tickets:customer_id' => 'The customer the ticket was opened for.',
    'privacy:metadata:tickets:subject' => 'The subject of the ticket.',
    'privacy:metadata:tickets:body' => 'The description of the ticket.',
    'privacy:metadata:tickets:created_at' => 'The time the ticket was opened.',
    'privacy:metadata:comments' => 'The comments on a ticket.',
    'privacy:metadata:comments:user_id' => 'The id of the user who wrote the comment.',
    'privacy:metadata:comments:deleted_at' => 'The time the author\'s data was deleted from the comment.',
    'privacy:metadata:comments:author' => 'The name of the author of the comment.',
    'privacy:metadata:comments:body' => 'The text of the comment.',
    'privacy:metadata:comments:created_at' => 'The time the comment was written.',
    'privacy:metadata:failed' => 'Background messages that failed for good, kept for a retry; a row records a user only when a user stamp of the message names that user.',
    'privacy:metadata:failed:body' => 'The message: a ticket id, and for an escalation a priority and a reason.',
    'privacy:metadata:failed:headers' => 'The headers of the message, including the id of every user a user stamp of the message names; the message runs as the last one.',
    'privacy:metadata:failed:transport' => 'The queue the message came from.',
    'privacy:metadata:failed:timecreated' => 'The time the message failed.',
    'privacy:metadata:customers' => 'The customers the help desk serves.',
    'privacy:metadata:customers:name' => 'The name of the customer.',
    'privacy:metadata:customers:email' => 'The email address of the customer.',
    'privacy:metadata:customers:phone' => 'The phone number of the customer.',
    'privacy:metadata:customers:company' => 'The company of the customer.',
    'privacy:metadata:agents' => 'The agents who work the help desk.',
    'privacy:metadata:agents:name' => 'The name of the agent.',
    'privacy:metadata:agents:user_id' => 'The id of the user who works as the agent.',
    'privacy:metadata:agents:email' => 'The email address of the agent.',
];
