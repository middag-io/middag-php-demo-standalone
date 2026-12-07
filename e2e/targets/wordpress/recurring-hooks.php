<?php

// SPDX-License-Identifier: Apache-2.0
// SPDX-FileCopyrightText: 2026 MIDDAG

declare(strict_types=1);

/**
 * middag-io/demo-standalone — standalone proof harness for the MIDDAG OSS stack.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

/*
 * Test-only probe of the E2E target contract (DEMO-004) on WordPress: for each
 * recurring command of the domain, the host hook the adapter projects it on
 * (WpRecurringProjection, WP-010), where (Action Scheduler or WP-Cron) and
 * whether the site has it scheduled now. Prints one JSON object keyed by the
 * short class name. It lives under e2e/ and never ships in an artifact.
 *
 * Usage: wp eval-file --use-include e2e/targets/wordpress/recurring-hooks.php
 */

use Middag\Demo\Helpdesk\Schedule\RemindStaleTicketsCommand;
use Middag\Demo\Helpdesk\Schedule\SweepSlaCommand;
use Middag\Demo\Helpdesk\Shell\WordPress\Kernel;
use Middag\Framework\Bus\Attribute\RecurringCommand;
use Middag\Framework\Bus\Schedule\RecurrenceKind;
use Middag\Framework\Bus\Schedule\RecurringCommandCatalog;
use Middag\Framework\Bus\Schedule\RecurringCommandDeclaration;
use Middag\WordPress\Bus\WpRecurringProjection;
use Middag\WordPress\Bus\WpScheduleTarget;

$declarations = [];

foreach ([SweepSlaCommand::class, RemindStaleTicketsCommand::class] as $class) {
    foreach ((new ReflectionClass($class))->getAttributes(RecurringCommand::class) as $attribute) {
        $recurring = $attribute->newInstance();
        $declarations[] = new RecurringCommandDeclaration(
            commandClass: $class,
            schedule: $recurring->schedule,
            kind: $recurring->cron !== null ? RecurrenceKind::Cron : RecurrenceKind::Frequency,
            cron: $recurring->cron,
            frequency: $recurring->every,
            timezone: $recurring->timezone,
            jitter: $recurring->jitter,
            arguments: $recurring->arguments,
            transports: is_string($recurring->transports) ? [$recurring->transports] : $recurring->transports,
            from: $recurring->from,
            until: $recurring->until,
        );
    }
}

$report = [];

foreach (WpRecurringProjection::plan(new RecurringCommandCatalog($declarations), Kernel::COMPONENT) as $scheduled) {
    $onActionScheduler = $scheduled->target !== WpScheduleTarget::WpCronInterval;
    $report[substr($scheduled->commandClass, (int) strrpos($scheduled->commandClass, '\\') + 1)] = [
        'hook' => $scheduled->hook,
        'host' => $onActionScheduler ? 'action-scheduler' : 'wp-cron',
        'scheduled' => $onActionScheduler ? as_has_scheduled_action($scheduled->hook) : wp_next_scheduled($scheduled->hook, [$scheduled->fingerprint]) !== false,
    ];
}

fwrite(STDOUT, json_encode($report, JSON_THROW_ON_ERROR) . "\n");
