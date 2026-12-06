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

namespace Middag\Demo\Helpdesk\Tests\Build;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The Docker worker is a bounded process: `messenger:consume` stops on a time
 * and a memory limit, and the compose service restarts it. DOCKER.md says so.
 *
 * @internal
 */
#[CoversNothing]
final class DockerWorkerTest extends TestCase
{
    private const string ROOT = __DIR__ . '/../..';

    #[Test]
    public function theWorkerConsumesWithATimeAndAMemoryLimit(): void
    {
        self::assertMatchesRegularExpression(
            '/^\s*exec php \S+ messenger:consume async scheduler_default --time-limit=\d+ --memory-limit=\d+M\s*$/m',
            $this->read('docker/entrypoint.sh'),
        );
    }

    #[Test]
    public function theComposeWorkerHasARestartPolicy(): void
    {
        self::assertSame(1, preg_match('/^  worker:\n((?:(?:    .*)?\n)+)/m', $this->read('docker-compose.yml'), $match));
        self::assertMatchesRegularExpression('/^    restart: (unless-stopped|always)$/m', $match[1]);
    }

    #[Test]
    public function dockerMdDocumentsTheLimitsAndTheRestart(): void
    {
        $doc = $this->read('DOCKER.md');

        self::assertStringContainsString('--time-limit=3600', $doc);
        self::assertStringContainsString('--memory-limit=128M', $doc);
        self::assertStringContainsString('restart: unless-stopped', $doc);
    }

    private function read(string $path): string
    {
        $contents = file_get_contents(self::ROOT . '/' . $path);
        self::assertIsString($contents);

        return $contents;
    }
}
