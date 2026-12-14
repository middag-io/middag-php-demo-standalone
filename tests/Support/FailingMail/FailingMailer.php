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

namespace Middag\Demo\Helpdesk\Tests\Support\FailingMail;

use Symfony\Component\DependencyInjection\Attribute\Exclude;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\RawMessage;

/**
 * Test-only mailer whose transport always fails, as a site without a working
 * mail setup does: each send counts the attempt and throws.
 */
#[Exclude]
final class FailingMailer implements MailerInterface
{
    public int $attempts = 0;

    public function send(RawMessage $message, ?Envelope $envelope = null): void
    {
        ++$this->attempts;

        throw new TransportException('The mail transport refused the message.');
    }
}
