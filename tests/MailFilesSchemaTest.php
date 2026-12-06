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

use Middag\Demo\Helpdesk\Notification\TicketCreatedNotifier;
use Middag\Demo\Helpdesk\Persistence\Model\Ticket;
use Middag\Demo\Helpdesk\Persistence\Repository\HelpdeskRepositories;
use Middag\Demo\Helpdesk\Persistence\Repository\TicketRepository;
use Middag\Demo\Helpdesk\Seed\HelpdeskSeeder;
use Middag\Demo\Helpdesk\Shell\Standalone\Mail\CaptureMailTransport;
use Middag\Demo\Helpdesk\Shell\Standalone\Schema\UserTable;
use Middag\Demo\Helpdesk\Tests\Support\DemoTestCase;
use Middag\Framework\Database\Contract\ConnectionAdapterInterface;
use Middag\Framework\Database\PrefixingSqlDialect;
use Middag\Framework\Database\Schema\SchemaAttributeReader;
use Middag\Framework\Database\Schema\SqliteSchemaBuilderAdapter;
use Middag\Framework\Database\StandardSqlDialect;
use Middag\Framework\Filesystem\Contract\FilesystemInterface;
use Middag\Framework\Filesystem\LocalFilesystem;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Mailer;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\NullTransport;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;

/**
 * The new-ticket mail with its attachment (captured, not sent), the files area,
 * a table declared by attribute, a prefixed SQL dialect and the seed summary.
 *
 * @internal
 */
#[CoversNothing]
final class MailFilesSchemaTest extends DemoTestCase
{
    private string $dir = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir() . '/demo_mail_' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->dir);
        parent::tearDown();
    }

    #[Test]
    public function newTicketMailCarriesTheSummaryAsAnAttachment(): void
    {
        self::assertInstanceOf(LocalFilesystem::class, $this->service(FilesystemInterface::class));

        $files = new LocalFilesystem($this->dir . '/files');
        $ticket = new Ticket(['subject' => 'VPN drops', 'priority' => 'high', 'channel' => 'email', 'customer_id' => 1, 'created_at' => time()]);
        $ticket->save();

        $id = (int) $ticket->getKey();
        $transport = new CaptureMailTransport(new NullTransport(), $this->dir . '/mail', false, 'test');

        (new TicketCreatedNotifier(new Mailer($transport), $files, $this->service(TicketRepository::class)))->notify($id);

        self::assertTrue($files->exists('tickets/' . $id . '/summary.txt'));
        self::assertStringContainsString('VPN drops', $files->read('tickets/' . $id . '/summary.txt'));

        $captured = CaptureMailTransport::captured($this->dir . '/mail');
        self::assertCount(1, $captured);
        $mail = $captured[0];
        self::assertSame(['"Help desk" <helpdesk@middag.io>'], $mail['to']);
        self::assertSame('"Demo" <noreply@middag.io>', $mail['from']);
        self::assertSame('New ticket #' . $id . ': VPN drops', $mail['subject']);
        self::assertSame(['ticket-' . $id . '.txt'], $mail['attachments']);

        $files->delete('tickets/' . $id . '/summary.txt');
        self::assertFalse($files->exists('tickets/' . $id . '/summary.txt'));
    }

    #[Test]
    public function theCaptureTransportHandsMailOnOutsideDebugAndTest(): void
    {
        $inner = new class implements TransportInterface {
            public int $sent = 0;

            public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
            {
                ++$this->sent;

                return null;
            }

            public function __toString(): string
            {
                return 'inner://';
            }
        };

        (new Mailer(new CaptureMailTransport($inner, $this->dir . '/mail', false, 'prod')))
            ->send((new Email())->from('a@middag.io')->to('b@middag.io')->subject('s')->text('t'));

        self::assertSame(1, $inner->sent);
        self::assertSame([], CaptureMailTransport::captured($this->dir . '/mail'));
    }

    #[Test]
    public function theCredentialStoreIsDeclaredByAttributeAndInstalled(): void
    {
        $descriptor = (new SchemaAttributeReader())->read(UserTable::class);

        self::assertSame('standalone_users', $descriptor['name']);
        self::assertContains('password_hash', array_column($descriptor['columns'], 'name'));
        self::assertTrue((new SqliteSchemaBuilderAdapter($this->service(ConnectionAdapterInterface::class)))->tableExists('standalone_users'));
    }

    #[Test]
    public function prefixedDialectQualifiesEveryTable(): void
    {
        $dialect = new PrefixingSqlDialect(new StandardSqlDialect(), 'mdl_');

        self::assertStringContainsString('mdl_helpdesk_tickets', $dialect->table('helpdesk_tickets'));
    }

    #[Test]
    public function seedReportsWhatItWroteAsASyncResult(): void
    {
        $first = HelpdeskSeeder::seed(HelpdeskRepositories::on($this->service(ConnectionAdapterInterface::class)));
        self::assertTrue($first->isFullSuccess());
        self::assertSame(12, $first->successCount);

        $again = HelpdeskSeeder::seed(HelpdeskRepositories::on($this->service(ConnectionAdapterInterface::class)));
        self::assertSame(0, $again->successCount, 'seeding is idempotent');
    }
}
