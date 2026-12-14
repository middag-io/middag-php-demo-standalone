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

use Middag\Demo\Helpdesk\Command\MailNewTicketCommand;
use Middag\Demo\Helpdesk\Persistence\Model\Ticket;
use Middag\Demo\Helpdesk\Tests\Support\DemoTestCase;
use Middag\Demo\Helpdesk\Tests\Support\FailingMail\FailingMailer;
use Middag\Demo\Helpdesk\Tests\Support\FailingMail\FailingMailModule;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;

/**
 * A mail transport that fails never fails the ticket creation: the request
 * records the ticket and leaves MailNewTicketCommand on the async transport,
 * and the mailer is first called by the worker. There the failure goes
 * through the retry strategy of the transport and lands in the failure
 * transport, and the ticket stays.
 *
 * @internal
 */
#[CoversNothing]
final class MailFailureTest extends DemoTestCase
{
    #[Test]
    public function theApiCreatesTheTicketAndQueuesTheMail(): void
    {
        $response = $this->handle('POST', '/api/tickets', ['subject' => 'No mail server', 'customer_id' => '1', 'priority' => 'normal', 'channel' => 'web'], ['HTTP_ACCEPT' => 'application/json']);

        self::assertSame(201, $response->getStatusCode(), (string) $response->getContent());
        $id = (int) ($this->json($response)['id'] ?? 0);
        self::assertInstanceOf(Ticket::class, Ticket::find($id), 'the ticket is saved');
        self::assertSame(1, $this->queuedOf(MailNewTicketCommand::class), 'the mail waits on the async transport');
        self::assertSame(0, $this->mailer()->attempts, 'the request never calls the mailer');
    }

    #[Test]
    public function theFormCreatesTheTicketAndQueuesTheMail(): void
    {
        $response = $this->handle('POST', '/tickets', ['subject' => 'No mail server from the form', 'customer_id' => '1', 'priority' => 'normal', 'channel' => 'web'], ['HTTP_REFERER' => 'http://localhost/tickets/new']);

        self::assertSame(303, $response->getStatusCode(), (string) $response->getContent());
        self::assertNotNull(Ticket::query()->where('subject', 'No mail server from the form')->first(), 'the ticket is saved');
        self::assertSame(1, $this->queuedOf(MailNewTicketCommand::class), 'the mail waits on the async transport');
        self::assertSame(0, $this->mailer()->attempts, 'the request never calls the mailer');
    }

    #[Test]
    public function theWorkerRetriesTheFailedMailThenParksItInTheFailureTransport(): void
    {
        $response = $this->handle('POST', '/api/tickets', ['subject' => 'Mail retried', 'customer_id' => '1', 'priority' => 'normal', 'channel' => 'web'], ['HTTP_ACCEPT' => 'application/json']);
        self::assertSame(201, $response->getStatusCode());
        $id = (int) ($this->json($response)['id'] ?? 0);

        // The retries wait out the strategy's delays (1 s, 2 s, 4 s).
        for ($round = 0; $round < 15 && 0 === $this->queuedOf(MailNewTicketCommand::class, 'failed'); ++$round) {
            $this->drain();
        }

        self::assertSame(4, $this->mailer()->attempts, 'the first attempt and three retries');
        self::assertSame(0, $this->queuedOf(MailNewTicketCommand::class), 'no retry is left on the async transport');
        self::assertSame(1, $this->queuedOf(MailNewTicketCommand::class, 'failed'), 'the mail is kept in the failure transport');
        self::assertInstanceOf(Ticket::class, Ticket::find($id), 'the ticket stays');
    }

    protected function extraModules(): array
    {
        return [FailingMailModule::class];
    }

    private function mailer(): FailingMailer
    {
        $mailer = $this->service(FailingMailer::class);
        self::assertInstanceOf(FailingMailer::class, $mailer);

        return $mailer;
    }
}
