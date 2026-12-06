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

namespace Middag\Demo\Helpdesk\Tests;

use Middag\Demo\Helpdesk\Shell\Standalone\Config\DemoEnv;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The `.env` files load in Symfony's order: `.env`, `.env.local` (not in
 * test), `.env.<env>`, `.env.<env>.local`; a later file wins over an earlier
 * one and the process environment wins over every file.
 *
 * @internal
 */
#[CoversNothing]
final class DotenvLoadingOrderTest extends TestCase
{
    /** @var array<string, mixed> */
    private array $env = [];

    /** @var array<string, mixed> */
    private array $server = [];

    private string $root = '';

    protected function setUp(): void
    {
        $this->env = $_ENV;
        $this->server = $_SERVER;
        unset($_ENV['SYMFONY_DOTENV_VARS'], $_SERVER['SYMFONY_DOTENV_VARS']);
        $this->root = sys_get_temp_dir() . '/demo-dotenv-' . bin2hex(random_bytes(4));
        mkdir($this->root);
    }

    protected function tearDown(): void
    {
        $_ENV = $this->env;
        $_SERVER = $this->server;

        foreach (glob($this->root . '/.env*') ?: [] as $file) {
            unlink($file);
        }

        rmdir($this->root);
    }

    #[Test]
    public function testEnvironmentSkipsDotEnvLocalAndLetsLaterFilesWin(): void
    {
        $this->write('.env', "DOTENV_A=base\nDOTENV_B=base\nDOTENV_C=base\nDOTENV_D=base\n");
        $this->write('.env.local', "DOTENV_A=local\n");
        $this->write('.env.test', "DOTENV_B=test\nDOTENV_C=test\n");
        $this->write('.env.test.local', "DOTENV_C=test-local\n");
        $_SERVER['DOTENV_D'] = 'process';

        DemoEnv::load($this->root, 'test');

        self::assertSame('base', DemoEnv::get('DOTENV_A'));
        self::assertSame('test', DemoEnv::get('DOTENV_B'));
        self::assertSame('test-local', DemoEnv::get('DOTENV_C'));
        self::assertSame('process', DemoEnv::get('DOTENV_D'));
    }

    #[Test]
    public function otherEnvironmentsReadDotEnvLocal(): void
    {
        $this->write('.env', "DOTENV_A=base\n");
        $this->write('.env.local', "DOTENV_A=local\n");
        $this->write('.env.test', "DOTENV_A=test\n");

        DemoEnv::load($this->root, 'dev');

        self::assertSame('local', DemoEnv::get('DOTENV_A'));
    }

    #[Test]
    public function environmentFileLoadsWithoutABaseDotEnv(): void
    {
        $this->write('.env.test', "DOTENV_A=test\n");

        DemoEnv::load($this->root, 'test');

        self::assertSame('test', DemoEnv::get('DOTENV_A'));
    }

    #[Test]
    public function theShellLoadsItsDotEnvTestUnderAppEnvTest(): void
    {
        unset($_ENV['DATABASE_URL'], $_SERVER['DATABASE_URL']);
        $_SERVER['APP_ENV'] = 'test';

        DemoEnv::load(__DIR__ . '/../shells/standalone');

        self::assertSame('pdo-sqlite:///:memory:', DemoEnv::get('DATABASE_URL'));
        self::assertSame('0', DemoEnv::get('RATE_LIMIT'));
    }

    private function write(string $name, string $contents): void
    {
        file_put_contents($this->root . '/' . $name, $contents);
    }
}
