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

use core\task\adhoc_task;
use Middag\Moodle\Domain\Task\Contract\AdhocServiceInterface;
use RuntimeException;

/**
 * Decorates the composition's adhoc service: its writes throw while {@see self::$refuse} is set.
 */
final class FailableAdhocService implements AdhocServiceInterface
{
    public static bool $refuse = false;

    public function __construct(private readonly AdhocServiceInterface $inner) {}

    public function create(string $classname, array $data = [], ?int $userid = null): adhoc_task
    {
        return $this->inner->create($classname, $data, $userid);
    }

    public function queue(adhoc_task $task, bool $avoidDuplicates = false): bool
    {
        if (self::$refuse) {
            throw new RuntimeException('The adhoc queue refuses writes.');
        }

        return $this->inner->queue($task, $avoidDuplicates);
    }

    public function rescheduleOrQueue(adhoc_task $task): void
    {
        if (self::$refuse) {
            throw new RuntimeException('The adhoc queue refuses writes.');
        }

        $this->inner->rescheduleOrQueue($task);
    }

    public function list(string $classname, bool $failedOnly = false): array
    {
        return $this->inner->list($classname, $failedOnly);
    }
}
