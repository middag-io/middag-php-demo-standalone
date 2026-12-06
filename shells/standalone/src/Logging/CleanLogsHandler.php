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

namespace Middag\Demo\Helpdesk\Shell\Standalone\Logging;

use Middag\Framework\Logging\CleanLogsCommand;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Handler for the framework's {@see CleanLogsCommand}, a recurring command
 * (daily at 04:00) that ships without a handler: the cleanup is the consumer's.
 * `config/services.php` registers it under its own class with the shell's
 * `var/log` directory, and `#[AsMessageHandler]` routes the command to it.
 *
 * It deletes the `*.log` files two levels under that directory
 * (`<dir>/<app>/<channel>/*.log`, the layout of the rotating logger) whose
 * modification time is older than $maxAgeDays, and returns how many such
 * files it found (each one is unlinked, failures silenced).
 */
#[AsMessageHandler]
final readonly class CleanLogsHandler
{
    public function __construct(
        private string $logDir,
        private LoggerInterface $logger,
        private int $maxAgeDays = 7,
    ) {}

    public function __invoke(CleanLogsCommand $command): int
    {
        $cutoff = time() - $this->maxAgeDays * 86400;
        $deleted = 0;

        foreach (glob($this->logDir . '/*/*/*.log') ?: [] as $file) {
            if (is_file($file) && filemtime($file) < $cutoff) {
                @unlink($file);
                ++$deleted;
            }
        }

        $this->logger->info('CleanLogsCommand handled', ['deleted' => $deleted, 'dir' => $this->logDir]);

        return $deleted;
    }
}
