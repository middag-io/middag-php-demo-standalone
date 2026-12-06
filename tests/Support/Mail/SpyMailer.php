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

namespace Middag\Demo\Helpdesk\Tests\Support\Mail;

use Symfony\Component\DependencyInjection\Attribute\Exclude;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;

/**
 * Test-only mailer: records the subject of each message instead of sending
 * it, so a test proves which mails the domain sent.
 */
#[Exclude]
final class SpyMailer implements MailerInterface
{
    /** @var list<string> */
    public array $subjects = [];

    public function send(RawMessage $message, ?Envelope $envelope = null): void
    {
        $this->subjects[] = $message instanceof Email ? (string) $message->getSubject() : '';
    }
}
