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

namespace Middag\Demo\Helpdesk\Tests\Shells\Moodle\Support;

use Middag\Moodle\Bus\AbstractMessengerAdhocTask;

/**
 * The help desk's adhoc task over {@see ConformanceKernel}: the same base
 * class as local_middaghelpdesk\task\messenger_adhoc_task, on the test kernel.
 */
final class ConformanceAdhocTask extends AbstractMessengerAdhocTask
{
    protected static function kernelClass(): string
    {
        return ConformanceKernel::class;
    }
}
