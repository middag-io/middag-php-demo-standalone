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

namespace Middag\Demo\Helpdesk\Tests\Http;

use Middag\Demo\Helpdesk\Shell\Standalone\Seed\UserSeeder;
use Middag\Demo\Helpdesk\Tests\Support\DemoTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;

/**
 * One row per code of the framework's error table that the demo produces: the
 * real demo request that yields it, with the status and the `error` code of
 * the JSON envelope.
 *
 * @internal
 */
#[CoversNothing]
final class ErrorCodesTableTest extends DemoTestCase
{
    private const array JSON = ['HTTP_ACCEPT' => 'application/json'];

    protected function setUp(): void
    {
        // The crash route that yields server_error exists only in fault mode.
        $_ENV['DEMO_FAULT_MODE'] = '1';
        parent::setUp();
    }

    protected function tearDown(): void
    {
        unset($_ENV['DEMO_FAULT_MODE']);
        parent::tearDown();
    }

    #[Test]
    public function notFound(): void
    {
        $this->assertRow(404, 'not_found', 'GET', '/tickets/999999');
    }

    #[Test]
    public function methodNotAllowed(): void
    {
        $this->assertRow(405, 'method_not_allowed', 'DELETE', '/tickets');
    }

    #[Test]
    public function validationFailed(): void
    {
        $body = $this->assertRow(422, 'validation_failed', 'POST', '/api/tickets', ['priority' => 'high']);

        self::assertArrayHasKey('subject', $body['errors']);
    }

    #[Test]
    public function csrfTokenMismatch(): void
    {
        $this->assertRow(403, 'csrf_token_mismatch', 'POST', '/api/tickets', ['subject' => 'No token', 'priority' => 'normal', 'channel' => 'web', 'customer_id' => 1], csrf: false);
    }

    #[Test]
    public function serverError(): void
    {
        $this->signIn(UserSeeder::SUPERVISOR_EMAIL);

        $body = $this->assertRow(500, 'server_error', 'GET', '/_test/crash');

        self::assertSame('Server Error', $body['message']);
    }

    /**
     * @param array<string, mixed> $params
     *
     * @return array<string, mixed>
     */
    private function assertRow(int $status, string $code, string $method, string $path, array $params = [], bool $csrf = true): array
    {
        $response = $this->handle($method, $path, $params, self::JSON, [], $csrf);

        self::assertSame($status, $response->getStatusCode());
        $body = $this->json($response);
        self::assertFalse($body['success']);
        self::assertSame($code, $body['error']);

        return $body;
    }
}
