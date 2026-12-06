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

namespace Middag\Demo\Helpdesk\Notification;

use Middag\Framework\Kernel\Contract\ConfigResolverInterface;
use Middag\Framework\Security\Contract\SignatureVerifierInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Outbound webhook per created ticket: a signed POST (HMAC over
 * `timestamp.body`), retried on 429, 5xx and transport failures. The URL and
 * the secret come from ConfigResolverInterface (`helpdesk_webhook_url`,
 * `helpdesk_webhook_secret`); without a URL nothing is sent. The client is the
 * composition's HTTP client, which refuses private destinations.
 */
final readonly class TicketWebhookNotifier
{
    public const string SIGNATURE_HEADER = 'X-Demo-Signature';

    public const string TIMESTAMP_HEADER = 'X-Demo-Timestamp';

    public const string URL_KEY = 'helpdesk_webhook_url';

    public const string SECRET_KEY = 'helpdesk_webhook_secret';

    private const int MAX_ATTEMPTS = 3;

    public function __construct(
        private HttpClientInterface $http,
        private SignatureVerifierInterface $signatures,
        private ConfigResolverInterface $config,
        private int $baseDelayMs = 200,
    ) {}

    public function enabled(): bool
    {
        return $this->config->get(self::URL_KEY) !== '';
    }

    /**
     * Send the event and return the last HTTP status (0 after a transport failure,
     * or when no URL is configured).
     *
     * @param array<string, mixed> $payload
     */
    public function notify(string $event, array $payload): int
    {
        $url = $this->config->get(self::URL_KEY);

        if ($url === '') {
            return 0;
        }

        $body = (string) json_encode(['event' => $event, 'data' => $payload], JSON_THROW_ON_ERROR);
        $status = 0;

        for ($attempt = 1; $attempt <= self::MAX_ATTEMPTS; ++$attempt) {
            $timestamp = (string) time();
            $retryAfter = null;

            try {
                $response = $this->http->request('POST', $url, [
                    'headers' => [
                        'Content-Type' => 'application/json',
                        self::TIMESTAMP_HEADER => $timestamp,
                        self::SIGNATURE_HEADER => $this->signatures->computeSignature($this->config->get(self::SECRET_KEY), $timestamp . '.' . $body),
                    ],
                    'body' => $body,
                ]);
                $status = $response->getStatusCode();
                $retryAfter = $response->getHeaders(false)['retry-after'][0] ?? null;
            } catch (TransportExceptionInterface) {
                $status = 0;
            }

            if ($status !== 0 && $status !== 429 && $status < 500) {
                return $status;
            }

            if ($attempt < self::MAX_ATTEMPTS) {
                usleep($this->delayMs($attempt, $retryAfter) * 1000);
            }
        }

        return $status;
    }

    private function delayMs(int $attempt, ?string $retryAfter): int
    {
        if ($retryAfter !== null && ctype_digit($retryAfter)) {
            return min(5000, (int) $retryAfter * 1000);
        }

        return $this->baseDelayMs * $attempt;
    }
}
