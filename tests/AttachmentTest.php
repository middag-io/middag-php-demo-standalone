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

use Middag\Demo\Helpdesk\Entity\Attachment;
use Middag\Demo\Helpdesk\Persistence\Repository\AttachmentRepository;
use Middag\Demo\Helpdesk\Tests\Support\DemoTestCase;
use Middag\Framework\Filesystem\Contract\FilesystemInterface;
use Middag\Framework\Http\Contract\AuthenticatorInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ticket attachments: the upload stored as pending under an upload token, the
 * form that carries the token back in its FileValue, the attach by token, and
 * the download of the stored bytes.
 *
 * @internal
 */
#[CoversNothing]
final class AttachmentTest extends DemoTestCase
{
    private const string CONTENTS = "line one\nline two\n";

    /** The session user DemoTestCase logs in. */
    private const int UPLOADER = 2;

    /** Another user of the demo. */
    private const int OTHER_USER = 3;

    private int $ticketId = 0;

    /** @var list<string> */
    private array $written = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->ticketId = $this->createTicket();
    }

    protected function tearDown(): void
    {
        $files = $this->service(FilesystemInterface::class);
        foreach ($this->written as $path) {
            if ($files->exists($path)) {
                $files->delete($path);
            }
        }
        parent::tearDown();
    }

    #[Test]
    public function uploadStoresAPendingFileAndTheFormCarriesItsToken(): void
    {
        $pending = $this->upload('notes.txt', self::CONTENTS);

        self::assertSame(Attachment::PENDING, $pending->status);
        self::assertSame(['notes.txt', 'text/plain', strlen(self::CONTENTS)], [$pending->name, $pending->type, $pending->size]);
        self::assertMatchesRegularExpression(Attachment::TOKEN_PATTERN, $pending->token);
        self::assertSame(self::CONTENTS, $this->service(FilesystemInterface::class)->read($pending->path()));
        // A random name with the inert `.bin` extension, never the client's
        // name or extension: every host's store accepts it, and the WordPress
        // protected store refuses a name without an extension.
        self::assertSame('attachments/' . $pending->token . '.bin', $pending->path());

        $form = $this->formPanel('?token=' . $pending->token);
        self::assertSame('/tickets/' . $this->ticketId . '/attachments', $form['action']);
        self::assertSame('file', $form['schema'][0]['component'] ?? null);
        self::assertSame([
            'url' => $this->downloadUrl($pending),
            'name' => 'notes.txt',
            'size' => strlen(self::CONTENTS),
            'type' => 'text/plain',
            'id' => (string) $pending->getId(),
            'uploadToken' => $pending->token,
        ], $form['values']['file']);
    }

    #[Test]
    public function theTokenSentBackAttachesTheFileAndItDownloads(): void
    {
        $pending = $this->upload('notes.txt', self::CONTENTS);
        $value = $this->formPanel('?token=' . $pending->token)['values']['file'];

        $response = $this->handle('POST', '/tickets/' . $this->ticketId . '/attachments', ['file' => $value]);

        self::assertSame(303, $response->getStatusCode());
        $attached = $this->attachments()->attachedTo($this->ticketId);
        self::assertCount(1, $attached);
        self::assertSame($pending->token, $attached[0]->token);

        $download = $this->handle('GET', $this->downloadUrl($attached[0]));
        self::assertSame(200, $download->getStatusCode());
        self::assertSame(self::CONTENTS, $download->getContent());
        self::assertStringStartsWith('text/plain', (string) $download->headers->get('Content-Type'));
        self::assertSame('nosniff', $download->headers->get('X-Content-Type-Options'));
        self::assertStringContainsString('attachment; filename=notes.txt', (string) $download->headers->get('Content-Disposition'));
    }

    #[Test]
    public function aForgedOrForeignTokenAttachesNothing(): void
    {
        $pending = $this->upload('notes.txt', self::CONTENTS);
        $other = $this->createTicket();

        $this->handle('POST', '/tickets/' . $this->ticketId . '/attachments', ['file' => ['url' => '/x', 'uploadToken' => '../../etc/passwd']]);
        $this->handle('POST', '/tickets/' . $other . '/attachments', ['file' => ['url' => '/x', 'uploadToken' => $pending->token]]);

        self::assertSame([], $this->attachments()->attachedTo($this->ticketId));
        self::assertSame([], $this->attachments()->attachedTo($other));
        self::assertSame(404, $this->handle('GET', '/tickets/' . $other . '/attachments/' . $pending->getId(), [], ['HTTP_ACCEPT' => 'application/json'])->getStatusCode());
    }

    #[Test]
    public function anotherUsersTokenNeitherShowsNorAttachesThePendingUpload(): void
    {
        $pending = $this->upload('notes.txt', self::CONTENTS);
        self::assertSame(self::UPLOADER, $pending->userId);
        $value = $this->formPanel('?token=' . $pending->token)['values']['file'];

        $this->service(AuthenticatorInterface::class)->login(self::OTHER_USER, ['name' => 'Other', 'capabilities' => ['helpdesk:access']]);

        $form = $this->formPanel('?token=' . $pending->token);
        self::assertArrayNotHasKey('file', $form['values'] ?? []);
        self::assertSame('/tickets/' . $this->ticketId . '/attachments/upload', $form['action']);

        $response = $this->handle('POST', '/tickets/' . $this->ticketId . '/attachments', ['file' => $value]);
        self::assertSame(303, $response->getStatusCode());
        self::assertSame([], $this->attachments()->attachedTo($this->ticketId));
        self::assertSame(Attachment::PENDING, $this->attachments()->find((int) $pending->getId())?->status);
    }

    #[Test]
    public function aPendingUploadDownloadsOnlyForItsUploader(): void
    {
        $pending = $this->upload('notes.txt', self::CONTENTS);

        $own = $this->handle('GET', $this->downloadUrl($pending), [], ['HTTP_ACCEPT' => 'application/json']);
        self::assertSame(200, $own->getStatusCode());
        self::assertSame(self::CONTENTS, $own->getContent());

        $this->service(AuthenticatorInterface::class)->login(self::OTHER_USER, ['name' => 'Other', 'capabilities' => ['helpdesk:access']]);
        $foreign = $this->handle('GET', $this->downloadUrl($pending), [], ['HTTP_ACCEPT' => 'application/json']);

        self::assertSame(404, $foreign->getStatusCode());
        self::assertStringNotContainsString(self::CONTENTS, (string) $foreign->getContent());
    }

    #[Test]
    public function anUploadPurgesStalePendingUploadsAndTheirFiles(): void
    {
        $stale = $this->upload('stale.txt', self::CONTENTS);
        $stale->createdAt = time() - Attachment::PENDING_TTL - 1;
        $this->attachments()->save($stale);

        $fresh = $this->upload('fresh.txt', self::CONTENTS);
        $attachedOld = $this->attach($this->upload('kept.txt', self::CONTENTS));
        $attachedOld->createdAt = time() - Attachment::PENDING_TTL - 1;
        $this->attachments()->save($attachedOld);

        $this->upload('next.txt', self::CONTENTS);

        $files = $this->service(FilesystemInterface::class);
        self::assertNull($this->attachments()->find((int) $stale->getId()));
        self::assertFalse($files->exists($stale->path()));
        self::assertNotNull($this->attachments()->find((int) $fresh->getId()));
        self::assertTrue($files->exists($fresh->path()));
        self::assertNotNull($this->attachments()->find((int) $attachedOld->getId()), 'attached files are never purged');
        self::assertTrue($files->exists($attachedOld->path()));
    }

    #[Test]
    public function purgeSkipsAPendingUploadWhoseFileIsGone(): void
    {
        $stale = $this->upload('stale.txt', self::CONTENTS);
        $stale->createdAt = time() - Attachment::PENDING_TTL - 1;
        $this->attachments()->save($stale);
        $this->service(FilesystemInterface::class)->delete($stale->path());

        self::assertSame(1, $this->attachments()->purgeStale($this->service(FilesystemInterface::class), time()));
        self::assertNull($this->attachments()->find((int) $stale->getId()));
    }

    #[Test]
    public function uploadRefusesAUserHoldingTheMaximumOfPendingUploads(): void
    {
        for ($i = 0; $i < Attachment::MAX_PENDING_PER_USER; ++$i) {
            $this->upload('notes-' . $i . '.txt', self::CONTENTS);
        }

        $refused = $this->post('one-more.txt', self::CONTENTS);

        self::assertSame(303, $refused->getStatusCode());
        self::assertSame('/tickets/' . $this->ticketId . '/attachments', $refused->headers->get('Location'));
        self::assertSame(Attachment::MAX_PENDING_PER_USER, $this->attachments()->pendingCount(self::UPLOADER));

        // The cap is per user: another user still uploads.
        $this->service(AuthenticatorInterface::class)->login(self::OTHER_USER, ['name' => 'Other', 'capabilities' => ['helpdesk:access']]);
        $this->upload('other.txt', self::CONTENTS);
        self::assertSame(1, $this->attachments()->pendingCount(self::OTHER_USER));
    }

    #[Test]
    public function aTicketHoldingTheMaximumOfAttachedFilesTakesNoMoreUploads(): void
    {
        // A pending upload made while the ticket still had room.
        $early = $this->upload('early.txt', self::CONTENTS);
        $earlyValue = $this->formPanel('?token=' . $early->token)['values']['file'];
        for ($i = 0; $i < Attachment::MAX_ATTACHED_PER_TICKET; ++$i) {
            $this->attach($this->upload('notes-' . $i . '.txt', self::CONTENTS));
        }

        $refused = $this->post('one-more.txt', self::CONTENTS);

        self::assertSame(303, $refused->getStatusCode());
        self::assertSame('/tickets/' . $this->ticketId . '/attachments', $refused->headers->get('Location'));
        self::assertSame(1, $this->attachments()->pendingCount(self::UPLOADER), 'the refused upload stored nothing');

        $this->handle('POST', '/tickets/' . $this->ticketId . '/attachments', ['file' => $earlyValue]);
        self::assertSame(Attachment::MAX_ATTACHED_PER_TICKET, $this->attachments()->attachedCount($this->ticketId));
        self::assertSame(Attachment::PENDING, $this->attachments()->find((int) $early->getId())?->status);

        // The cap is per ticket: another ticket still takes uploads.
        $this->ticketId = $this->createTicket();
        $this->upload('elsewhere.txt', self::CONTENTS);
    }

    #[Test]
    public function uploadRefusesAnUnlistedTypeAndAnOversizedFile(): void
    {
        $this->post('script.php', '<?php echo 1;');
        $this->post('large.txt', str_repeat('a', 1024 * 1024 + 1));

        self::assertSame(0, $this->attachments()->countAll());
    }

    /** The download URL of an attachment at the root of the app. */
    private function downloadUrl(Attachment $attachment): string
    {
        return '/tickets/' . $attachment->ticketId . '/attachments/' . $attachment->getId();
    }

    private function attachments(): AttachmentRepository
    {
        return $this->service(AttachmentRepository::class);
    }

    private function createTicket(): int
    {
        $response = $this->handle('POST', '/api/tickets', ['subject' => 'Attachment ticket', 'customer_id' => '1', 'priority' => 'normal', 'channel' => 'web'], ['HTTP_ACCEPT' => 'application/json']);

        return (int) $this->json($response)['id'];
    }

    private function upload(string $name, string $contents): Attachment
    {
        $response = $this->post($name, $contents);
        self::assertSame(303, $response->getStatusCode());
        $location = (string) $response->headers->get('Location');
        self::assertStringStartsWith('/tickets/' . $this->ticketId . '/attachments?token=', $location);

        $pending = $this->attachments()->findPending($this->ticketId, (int) $this->signedInId(), substr($location, (int) strpos($location, '=') + 1));
        self::assertInstanceOf(Attachment::class, $pending);
        $this->written[] = $pending->path();

        return $pending;
    }

    private function attach(Attachment $pending): Attachment
    {
        $value = $this->formPanel('?token=' . $pending->token)['values']['file'];
        $this->handle('POST', '/tickets/' . $this->ticketId . '/attachments', ['file' => $value]);
        $attached = $this->attachments()->find((int) $pending->getId());
        self::assertInstanceOf(Attachment::class, $attached);
        self::assertSame(Attachment::ATTACHED, $attached->status);

        return $attached;
    }

    private function post(string $name, string $contents): Response
    {
        $tmp = (string) tempnam(sys_get_temp_dir(), 'att');
        file_put_contents($tmp, $contents);

        return $this->handle('POST', '/tickets/' . $this->ticketId . '/attachments/upload', [], [], ['file' => new UploadedFile($tmp, $name, null, null, true)]);
    }

    /** @return array<string, mixed> */
    private function formPanel(string $query): array
    {
        $props = $this->json($this->handle('GET', '/tickets/' . $this->ticketId . '/attachments' . $query, [], ['HTTP_X_INERTIA' => 'true']))['props'];
        foreach ($props['contract']['layout']['regions']['content'] ?? [] as $block) {
            if (($block['type'] ?? null) === 'form_panel') {
                return $block['data'];
            }
        }
        self::fail('No form_panel on the attachments page.');
    }
}
