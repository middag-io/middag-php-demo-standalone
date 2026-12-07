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

use RuntimeException;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

/**
 * An in-memory failure transport whose sends throw while
 * {@see self::$failSends} is set.
 */
final class FailableFailureTransport extends InMemoryTransport
{
    public static bool $failSends = false;

    public function send(Envelope $envelope): Envelope
    {
        if (self::$failSends) {
            throw new RuntimeException('The failure transport refuses writes.');
        }

        return parent::send($envelope);
    }
}
