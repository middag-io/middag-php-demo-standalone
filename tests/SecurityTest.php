<?php

declare(strict_types=1);

/**
 * middag-io/demo-standalone — standalone proof harness for the MIDDAG OSS stack.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Demo\Helpdesk\Tests;

use Middag\Demo\Helpdesk\Notification\TicketWebhookNotifier;
use Middag\Demo\Helpdesk\Shell\Standalone\Entity\User;
use Middag\Demo\Helpdesk\Shell\Standalone\Persistence\UserRepository;
use Middag\Demo\Helpdesk\Shell\Standalone\Seed\UserSeeder;
use Middag\Demo\Helpdesk\Tests\Support\DemoTestCase;
use Middag\Framework\Kernel\Bootstrap\EnvConfigResolver;
use Middag\Framework\Security\Contract\SignatureVerifierInterface;
use Middag\Framework\Security\Enum\SignatureEncoding;
use Middag\Framework\Security\HmacSignatureVerifier;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\PasswordHasher\Hasher\NativePasswordHasher;
use Symfony\Component\PasswordHasher\PasswordHasherInterface;

/**
 * Login through the framework password hasher, and the outbound webhook: signed
 * with the HMAC verifier, sent through the framework HTTP client and retried by
 * the retry policy against a throwaway local receiver.
 *
 * @internal
 */
#[CoversNothing]
final class SecurityTest extends DemoTestCase
{
    /** @var null|resource */
    private $server;

    private string $log = '';

    protected function tearDown(): void
    {
        if (\is_resource($this->server)) {
            proc_terminate($this->server);
            proc_close($this->server);
        }
        if ($this->log !== '' && is_file($this->log)) {
            unlink($this->log);
        }
        parent::tearDown();
    }

    #[Test]
    public function responsesCarryTheSecurityHeadersOfTheComposition(): void
    {
        $response = $this->handle('GET', '/help');

        self::assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        self::assertSame("frame-ancestors 'self'", $response->headers->get('Content-Security-Policy'));
        self::assertSame('strict-origin-when-cross-origin', $response->headers->get('Referrer-Policy'));
    }

    #[Test]
    public function seededUserVerifiesThroughThePasswordHasher(): void
    {
        $hasher = $this->service(PasswordHasherInterface::class);
        self::assertInstanceOf(NativePasswordHasher::class, $hasher);

        $user = $this->service(UserRepository::class)->findByEmail(UserSeeder::SUPERVISOR_EMAIL);
        self::assertInstanceOf(User::class, $user);
        self::assertTrue($hasher->verify($user->passwordHash, UserSeeder::DEFAULT_PASSWORD));
        self::assertFalse($hasher->verify($user->passwordHash, 'wrong'));
        self::assertFalse($hasher->needsRehash($user->passwordHash));
    }

    #[Test]
    public function passwordVerifyTakesTheHashFirst(): void
    {
        $hasher = $this->service(PasswordHasherInterface::class);
        $hash = $hasher->hash('s3cret-pass');

        self::assertTrue($hasher->verify($hash, 's3cret-pass'));
        self::assertFalse($hasher->verify('s3cret-pass', $hash), 'hash and password swapped never verify');
    }

    #[Test]
    public function webhookIsSignedSentAndRetriedOnce(): void
    {
        $url = $this->startReceiver();
        $verifier = $this->service(SignatureVerifierInterface::class);
        self::assertInstanceOf(HmacSignatureVerifier::class, $verifier);

        // The composition's client refuses private destinations, so the local
        // receiver is reached through a plain client here.
        $config = new EnvConfigResolver(['HELPDESK_WEBHOOK_URL' => $url, 'HELPDESK_WEBHOOK_SECRET' => 'shared-secret']);
        $notifier = new TicketWebhookNotifier(HttpClient::create(), $verifier, $config, 10);
        $status = $notifier->notify('ticket.created', ['id' => 42]);

        self::assertSame(200, $status, 'the second attempt succeeds');
        $attempts = array_map(static fn (string $line): array => (array) json_decode($line, true), (array) file($this->log, FILE_IGNORE_NEW_LINES));
        self::assertCount(2, $attempts, 'the 503 was retried exactly once');

        $last = $attempts[1];
        self::assertTrue($verifier->verify('shared-secret', $last['timestamp'] . '.' . $last['body'], (string) $last['signature']));
        self::assertFalse($verifier->verify('other-secret', $last['timestamp'] . '.' . $last['body'], (string) $last['signature']));
        self::assertTrue($verifier->isFresh((int) $last['timestamp'], 300));
        self::assertSame(['event' => 'ticket.created', 'data' => ['id' => 42]], json_decode((string) $last['body'], true));
    }

    #[Test]
    public function base64EncodingSignsTheSamePayloadDifferently(): void
    {
        $hex = new HmacSignatureVerifier('sha256', SignatureEncoding::Hex);
        $base64 = new HmacSignatureVerifier('sha256', SignatureEncoding::Base64);

        self::assertSame(base64_encode((string) hex2bin($hex->computeSignature('k', 'p'))), $base64->computeSignature('k', 'p'));
    }

    private function startReceiver(): string
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        if ($socket === false) {
            throw new RuntimeException('No free port for the webhook receiver.');
        }
        $port = (int) substr((string) strrchr((string) stream_socket_get_name($socket, false), ':'), 1);
        fclose($socket);

        $this->log = (string) tempnam(sys_get_temp_dir(), 'demo-webhook-');
        unlink($this->log);
        $router = __DIR__ . '/../tests/Fixtures/webhook-receiver.php';
        $this->server = proc_open(
            [PHP_BINARY, '-S', '127.0.0.1:' . $port, $router],
            [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
            $pipes,
            null,
            ['WEBHOOK_LOG' => $this->log] + getenv(),
        );

        for ($i = 0; $i < 50; ++$i) {
            $probe = @fsockopen('127.0.0.1', $port);
            if ($probe !== false) {
                fclose($probe);

                return 'http://127.0.0.1:' . $port . '/hook';
            }
            usleep(100_000);
        }

        throw new RuntimeException('The webhook receiver did not start.');
    }
}
