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

use Middag\Demo\Helpdesk\Shell\Standalone\Maintenance\FlagFileMaintenanceGate;
use Middag\Demo\Helpdesk\Shell\Standalone\Seed\UserSeeder;
use Middag\Demo\Helpdesk\Tests\Support\Container\Faulty\FaultyModule;
use Middag\Demo\Helpdesk\Tests\Support\DemoTestCase;
use Middag\Framework\Kernel\Contract\MaintenanceGateInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

/**
 * DEMO_FAULT_MODE=1: the faulty module is isolated by the boot failure policy and
 * shown on the dashboard, and the maintenance gate follows its flag file.
 *
 * @internal
 */
#[CoversNothing]
final class FaultModeTest extends DemoTestCase
{
    private string $flag = '';

    protected function setUp(): void
    {
        $_ENV['DEMO_FAULT_MODE'] = '1';
        parent::setUp();
        $this->signIn(UserSeeder::SUPERVISOR_EMAIL);
        $this->flag = self::projectRoot() . '/shells/standalone/var/maintenance.flag';
    }

    protected function tearDown(): void
    {
        unset($_ENV['DEMO_FAULT_MODE']);
        if (is_file($this->flag)) {
            unlink($this->flag);
        }
        parent::tearDown();
    }

    #[Test]
    public function aModuleThatFailsToBootStopsTheApplication(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('The faulty module refuses to boot.');

        self::compose([FaultyModule::class]);
    }

    #[Test]
    public function maintenanceFlagClosesTheApplication(): void
    {
        self::assertInstanceOf(FlagFileMaintenanceGate::class, $this->service(MaintenanceGateInterface::class));
        self::assertSame(200, $this->handle('GET', '/help')->getStatusCode());

        touch($this->flag);
        $closed = $this->handle('GET', '/help');

        self::assertSame(503, $closed->getStatusCode());
        self::assertStringContainsString('Down for maintenance', (string) $closed->getContent());

        unlink($this->flag);
        self::assertSame(200, $this->handle('GET', '/help')->getStatusCode());
    }

    #[Test]
    public function crashRouteAnswersWithTheServerErrorPage(): void
    {
        $response = $this->handle('GET', '/_test/crash');

        self::assertSame(500, $response->getStatusCode());
        self::assertStringContainsString('data-testid="error-page-title"', (string) $response->getContent());
    }

    #[Test]
    public function outboxRouteListsTheCapturedMail(): void
    {
        $subject = 'Outbox probe ' . bin2hex(random_bytes(4));
        $this->service(MailerInterface::class)->send((new Email())->from('noreply@middag.io')->to('probe@middag.io')->subject($subject)->text('Body.'));

        $response = $this->handle('GET', '/_test/outbox', [], ['HTTP_ACCEPT' => 'application/json']);

        self::assertSame(200, $response->getStatusCode());
        $subjects = array_column($this->json($response)['data'] ?? [], 'subject');
        self::assertContains($subject, $subjects);
    }
}
