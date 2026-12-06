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

namespace Middag\Demo\Helpdesk\Shell\Standalone\Mail;

use Middag\Demo\Helpdesk\Shell\Standalone\Config\DemoEnv;
use Symfony\Component\DependencyInjection\Attribute\Exclude;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Part\DataPart;
use Symfony\Component\Mime\RawMessage;

/**
 * The standalone outbox: writes each message to `var/mail/` as JSON, because
 * the standalone app has no host mailer. It decorates the composition's mail
 * transport (config/services.php) and captures only when debug is on, in the
 * `test` environment or with `MAIL_CAPTURE=1`; otherwise it hands the message
 * to the inner transport. Files older than one day are deleted at each write.
 */
#[Exclude]
final readonly class CaptureMailTransport implements TransportInterface
{
    private const int MAX_AGE_SECONDS = 86400;

    public function __construct(
        private TransportInterface $inner,
        private string $directory,
        private bool $debug = false,
        private string $environment = 'prod',
    ) {}

    public function __toString(): string
    {
        return 'capture://' . $this->directory;
    }

    public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
    {
        if (!$this->captures()) {
            return $this->inner->send($message, $envelope);
        }

        $envelope ??= Envelope::create($message);

        if (!is_dir($this->directory)) {
            @mkdir($this->directory, 0775, true);
        }

        $this->prune();

        $record = ['to' => array_map(static fn (Address $to): string => $to->toString(), $envelope->getRecipients()), 'from' => $envelope->getSender()->toString()];

        if ($message instanceof Email) {
            $record['subject'] = (string) $message->getSubject();
            $record['body'] = (string) $message->getTextBody();
            $record['attachments'] = array_map(static fn (DataPart $part): string => (string) $part->getFilename(), $message->getAttachments());
        }

        // Unique per message: the built-in server runs each request in a fresh
        // process, so a per-instance counter would collide within one second.
        $name = sprintf('%s-%s.json', date('YmdHis'), bin2hex(random_bytes(4)));
        file_put_contents($this->directory . '/' . $name, (string) json_encode($record, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        return new SentMessage($message, $envelope);
    }

    /**
     * The captured messages, oldest first.
     *
     * @return list<array<string, mixed>>
     */
    public static function captured(string $directory): array
    {
        $files = glob($directory . '/*.json') ?: [];
        sort($files);
        $mails = [];

        foreach ($files as $file) {
            $mail = json_decode((string) file_get_contents($file), true);

            if (\is_array($mail)) {
                $mails[] = ['id' => basename($file, '.json')] + $mail;
            }
        }

        return $mails;
    }

    private function captures(): bool
    {
        return $this->debug || 'test' === $this->environment || DemoEnv::flag('MAIL_CAPTURE');
    }

    private function prune(): void
    {
        foreach (glob($this->directory . '/*.json') ?: [] as $file) {
            if (filemtime($file) < time() - self::MAX_AGE_SECONDS) {
                @unlink($file);
            }
        }
    }
}
