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

namespace local_middaghelpdesk\privacy;

use context;
use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\core_userlist_provider;
use core_privacy\local\request\userlist;
use Middag\Demo\Helpdesk\Shell\Moodle\Kernel;
use Middag\Moodle\Privacy\PrivacyProvider;

// Moodle's privacy manager loads this class without lib.php.
require_once __DIR__ . '/../../vendor/autoload.php';

/**
 * The plugin's privacy provider. Every request goes to the adapter's
 * delegate with the plugin's kernel (MDL-009), which calls the plugin's
 * HelpdeskPrivacyRepository; a failed boot throws, so the privacy manager
 * reports the component failed instead of reading an empty answer.
 */
final class provider implements \core_privacy\local\metadata\provider, \core_privacy\local\request\plugin\provider, core_userlist_provider
{
    /** The tables that hold personal data, each with its fields and summary string. */
    public const array TABLES = [
        'local_middaghelpdesk_attachments' => [
            'fields' => [
                'user_id' => 'privacy:metadata:attachments:user_id',
                'ticket_id' => 'privacy:metadata:attachments:ticket_id',
                'name' => 'privacy:metadata:attachments:name',
                'type' => 'privacy:metadata:attachments:type',
                'size' => 'privacy:metadata:attachments:size',
                'created_at' => 'privacy:metadata:attachments:created_at',
            ],
            'summary' => 'privacy:metadata:attachments',
        ],
        'local_middaghelpdesk_tickets' => [
            'fields' => [
                'user_id' => 'privacy:metadata:tickets:user_id',
                'assignee_user_id' => 'privacy:metadata:tickets:assignee_user_id',
                'customer_id' => 'privacy:metadata:tickets:customer_id',
                'subject' => 'privacy:metadata:tickets:subject',
                'body' => 'privacy:metadata:tickets:body',
                'tags' => 'privacy:metadata:tickets:tags',
                'created_at' => 'privacy:metadata:tickets:created_at',
            ],
            'summary' => 'privacy:metadata:tickets',
        ],
        'local_middaghelpdesk_comments' => [
            'fields' => [
                'user_id' => 'privacy:metadata:comments:user_id',
                'author' => 'privacy:metadata:comments:author',
                'body' => 'privacy:metadata:comments:body',
                'created_at' => 'privacy:metadata:comments:created_at',
                'deleted_at' => 'privacy:metadata:comments:deleted_at',
            ],
            'summary' => 'privacy:metadata:comments',
        ],
        'local_middaghelpdesk_failed' => [
            'fields' => [
                'body' => 'privacy:metadata:failed:body',
                'headers' => 'privacy:metadata:failed:headers',
                'transport' => 'privacy:metadata:failed:transport',
                'timecreated' => 'privacy:metadata:failed:timecreated',
            ],
            'summary' => 'privacy:metadata:failed',
        ],
        'local_middaghelpdesk_customers' => [
            'fields' => [
                'name' => 'privacy:metadata:customers:name',
                'email' => 'privacy:metadata:customers:email',
                'phone' => 'privacy:metadata:customers:phone',
                'company' => 'privacy:metadata:customers:company',
            ],
            'summary' => 'privacy:metadata:customers',
        ],
        'local_middaghelpdesk_agents' => [
            'fields' => [
                'name' => 'privacy:metadata:agents:name',
                'user_id' => 'privacy:metadata:agents:user_id',
                'email' => 'privacy:metadata:agents:email',
            ],
            'summary' => 'privacy:metadata:agents',
        ],
    ];

    public static function get_metadata(collection $collection): collection
    {
        $collection = PrivacyProvider::metadata($collection, self::TABLES);
        // The new-ticket mail goes to the help desk's own mailbox, outside the site.
        $collection->add_external_location_link('helpdesk_mail', [
            'subject' => 'privacy:metadata:helpdesk_mail:subject',
            'priority' => 'privacy:metadata:helpdesk_mail:priority',
        ], 'privacy:metadata:helpdesk_mail');

        return $collection;
    }

    public static function get_contexts_for_userid(int $userid): contextlist
    {
        return PrivacyProvider::get_contexts_for_userid(Kernel::class, $userid);
    }

    public static function export_user_data(approved_contextlist $contextlist): void
    {
        PrivacyProvider::export_user_data(Kernel::class, $contextlist);
    }

    public static function delete_data_for_all_users_in_context(context $context): void
    {
        PrivacyProvider::delete_data_for_all_users_in_context(Kernel::class, $context);
    }

    public static function delete_data_for_user(approved_contextlist $contextlist): void
    {
        PrivacyProvider::delete_data_for_user(Kernel::class, $contextlist);
    }

    public static function get_users_in_context(userlist $userlist): void
    {
        PrivacyProvider::get_users_in_context(Kernel::class, $userlist);
    }

    public static function delete_data_for_users(approved_userlist $userlist): void
    {
        PrivacyProvider::delete_data_for_users(Kernel::class, $userlist);
    }
}
