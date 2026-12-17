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

namespace Middag\Demo\Helpdesk\Http;

use Middag\Demo\Helpdesk\Entity\Attachment;
use Middag\Demo\Helpdesk\Form\AttachmentForm;
use Middag\Demo\Helpdesk\Http\Concerns\RendersPages;
use Middag\Demo\Helpdesk\Persistence\Repository\AttachmentRepository;
use Middag\Demo\Helpdesk\Persistence\Repository\TicketRepository;
use Middag\Demo\Helpdesk\Security\AccessCapability;
use Middag\Framework\Exception\MiddagNotFoundException;
use Middag\Framework\Filesystem\Contract\FilesystemInterface;
use Middag\Framework\Form\Renderer\RendererRegistry;
use Middag\Framework\Http\Attribute\Auth;
use Middag\Framework\Http\Contract\AuthenticatorInterface;
use Middag\Framework\Http\Controller\AbstractController;
use Middag\Framework\Http\Inertia\InertiaResponse;
use Middag\Ui\Action\ActionTarget;
use Middag\Ui\Form\FileValue;
use Middag\Ui\Page\PageBuilder;
use Middag\Ui\Region\RegionBuilder;
use Middag\Ui\Shared\Enum\ActionIntent;
use Middag\Ui\Shared\Enum\RenderTarget;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapUploadedFile;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Ticket attachments: the host side of the free file field's upload flow.
 *
 * The free FileUploadField posts the picked file with the form (multipart). The
 * demo, as the host, stores it in the files area as a pending upload under a
 * random upload token and renders the form again with the stored file as a
 * FileValue that carries the token. Submitting that form sends the FileValue
 * back untouched; the token finds the pending upload, which becomes attached.
 * A pending upload belongs to its uploader: another user's token finds nothing.
 * Attached files are listed with a download link.
 */
#[Auth(capabilities: [AccessCapability::KEY])]
final class AttachmentController extends AbstractController
{
    use RendersPages;

    public function __construct(
        private readonly RendererRegistry $renderers,
        private readonly AttachmentForm $form,
        private readonly FilesystemInterface $files,
        private readonly AuthenticatorInterface $auth,
        private readonly TicketRepository $tickets,
        private readonly AttachmentRepository $attachments,
    ) {}

    /**
     * GET /tickets/{id}/attachments — the form and the attached files. With a
     * pending `token` the form holds the uploaded file and attaches it.
     */
    #[Route('/tickets/{id}/attachments', name: 'tickets.attachments', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function index(int $id): InertiaResponse
    {
        \assert($this->request instanceof Request);

        $ticket = $this->tickets->get($id);
        $pending = $this->attachments->findPending($id, $this->userId(), (string) $this->request->query->get('token', ''));

        $schema = $this->renderers->get(RenderTarget::Props)->render($this->form)->props['schema'] ?? [];
        $values = $pending instanceof Attachment ? ['file' => $this->fileValue($pending)] : [];
        $action = $this->generateUrl($pending instanceof Attachment ? 'tickets.attachments.attach' : 'tickets.attachments.upload', ['id' => $id]);
        $links = array_map(
            fn (Attachment $a): array => [
                'label' => $a->name,
                'href' => $this->downloadUrl($a),
                'description' => $a->type . ' · ' . $a->size . ' bytes',
                // A plain anchor: Inertia would try to render the file as a page.
                'external' => true,
            ],
            $this->attachments->attachedTo($id),
        );

        $contract = PageBuilder::page('demo.tickets.attachments')
            ->shell('basic')
            ->layout('stack')
            ->title('Attachments')
            ->subtitle('#' . $id . ' · ' . $ticket->subject)
            ->actions([
                PageBuilder::action('back', 'Back to ticket', ActionTarget::link($this->generateUrl('tickets.show', ['id' => $id])), ActionIntent::Secondary, 'arrow-left'),
            ])
            ->region('content', function (RegionBuilder $region) use ($pending, $action, $schema, $values, $links): void {
                $region->formPanel(
                    'attachment',
                    $action,
                    'POST',
                    $schema,
                    $values,
                    null,
                    ['meta' => ['submitLabel' => $pending instanceof Attachment ? 'Attach file' : 'Upload']],
                );
                if ($links !== []) {
                    $region->linkList('files', $links);
                }
            })
            ->build();

        return $this->page($contract);
    }

    /**
     * POST /tickets/{id}/attachments/upload — stores the posted file as a pending
     * upload and sends the browser back to the form, which now holds it. Stale
     * pending uploads are purged first; a user holding the maximum of pending
     * uploads is refused until one is attached or expires, and a ticket holding
     * the maximum of attached files takes no more uploads.
     */
    #[Route('/tickets/{id}/attachments/upload', name: 'tickets.attachments.upload', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function upload(int $id, #[MapUploadedFile] ?UploadedFile $file = null): RedirectResponse
    {
        $this->tickets->get($id);
        $this->attachments->purgeStale($this->files, time());
        $error = $this->uploadError($file) ?? $this->quotaError($id);
        if ($error !== null || !$file instanceof UploadedFile) {
            $this->flash('error', $error ?? 'Choose a file to upload.');

            return $this->redirectToRoute('tickets.attachments', ['id' => $id], Response::HTTP_SEE_OTHER);
        }

        $contents = file_get_contents($file->getPathname());
        if ($contents === false) {
            $this->flash('error', 'The upload could not be read.');

            return $this->redirectToRoute('tickets.attachments', ['id' => $id], Response::HTTP_SEE_OTHER);
        }

        $attachment = new Attachment(
            id: null,
            ticketId: $id,
            userId: $this->userId(),
            token: bin2hex(random_bytes(16)),
            name: $this->displayName($file->getClientOriginalName()),
            type: AttachmentForm::TYPES[strtolower($file->getClientOriginalExtension())],
            size: strlen($contents),
            status: Attachment::PENDING,
            createdAt: time(),
        );
        $this->files->write($attachment->path(), $contents);
        $this->attachments->save($attachment);
        $this->flash('info', 'Uploaded. Attach the file to keep it on the ticket.');

        return $this->redirectToRoute('tickets.attachments', ['id' => $id, 'token' => $attachment->token], Response::HTTP_SEE_OTHER);
    }

    /**
     * POST /tickets/{id}/attachments — the form sends the FileValue back; its
     * upload token turns the ticket's pending upload into an attachment.
     */
    #[Route('/tickets/{id}/attachments', name: 'tickets.attachments.attach', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function attach(int $id): RedirectResponse
    {
        \assert($this->request instanceof Request);

        $this->tickets->get($id);
        $value = $this->request->getPayload()->all()['file'] ?? null;
        $token = is_array($value) && is_string($value['uploadToken'] ?? null) ? $value['uploadToken'] : '';
        $attachment = $this->attachments->findPending($id, $this->userId(), $token);

        if (!$attachment instanceof Attachment) {
            $this->flash('error', 'Upload a file first.');

            return $this->redirectToRoute('tickets.attachments', ['id' => $id], Response::HTTP_SEE_OTHER);
        }

        // Pending uploads made before the ticket filled up must not pass the cap.
        if ($this->attachments->attachedCount($id) >= Attachment::MAX_ATTACHED_PER_TICKET) {
            $this->flash('error', $this->ticketFullMessage());

            return $this->redirectToRoute('tickets.attachments', ['id' => $id], Response::HTTP_SEE_OTHER);
        }

        $attachment->status = Attachment::ATTACHED;
        $this->attachments->save($attachment);
        $this->flash('success', 'File attached.');

        return $this->redirectToRoute('tickets.attachments', ['id' => $id], Response::HTTP_SEE_OTHER);
    }

    /**
     * GET /tickets/{id}/attachments/{attachment} — the stored bytes as a download.
     * An attached file downloads for anyone signed in; a pending upload only for
     * its uploader, so the form can preview it.
     */
    #[Route('/tickets/{id}/attachments/{attachment}', name: 'tickets.attachments.download', requirements: ['id' => '\d+', 'attachment' => '\d+'], methods: ['GET'])]
    public function download(int $id, int $attachment): Response
    {
        $file = $this->attachments->find($attachment);
        if (!$file instanceof Attachment
            || $file->ticketId !== $id
            || !$file->isDownloadableBy($this->userId())
            || !$this->files->exists($file->path())) {
            throw new MiddagNotFoundException('Attachment not found.');
        }

        $response = new Response($this->files->read($file->path()), Response::HTTP_OK, [
            'Content-Type' => $file->type,
            'X-Content-Type-Options' => 'nosniff',
        ]);
        $response->headers->set('Content-Disposition', HeaderUtils::makeDisposition(
            HeaderUtils::DISPOSITION_ATTACHMENT,
            $file->name,
            (string) preg_replace('/[^A-Za-z0-9._-]/', '_', $file->name),
        ));

        return $response;
    }

    /** The download route of an attachment. */
    private function downloadUrl(Attachment $attachment): string
    {
        return $this->generateUrl('tickets.attachments.download', ['id' => $attachment->ticketId, 'attachment' => (int) $attachment->getId()]);
    }

    /** The session user's id; the route is login-gated, so it is set. */
    private function userId(): int
    {
        return (int) $this->auth->id();
    }

    /** The stored upload as the file field's value, upload token included. */
    private function fileValue(Attachment $attachment): FileValue
    {
        return new FileValue(
            url: $this->downloadUrl($attachment),
            name: $attachment->name,
            size: $attachment->size,
            type: $attachment->type,
            id: (string) $attachment->getId(),
            uploadToken: $attachment->token,
        );
    }

    /** Why the posted value is not an acceptable upload, or null when it is. */
    private function uploadError(?UploadedFile $file): ?string
    {
        if (!$file instanceof UploadedFile || !$file->isValid()) {
            return 'Choose a file to upload.';
        }
        if (!isset(AttachmentForm::TYPES[strtolower($file->getClientOriginalExtension())])) {
            return 'Upload a .txt, .csv, .png or .pdf file.';
        }
        if ((int) $file->getSize() > AttachmentForm::MAX_SIZE) {
            return 'The file is larger than 1 MB.';
        }

        return null;
    }

    /** Why the session user may not upload another file to this ticket now, or null. */
    private function quotaError(int $ticketId): ?string
    {
        if ($this->attachments->attachedCount($ticketId) >= Attachment::MAX_ATTACHED_PER_TICKET) {
            return $this->ticketFullMessage();
        }
        if ($this->attachments->pendingCount($this->userId()) >= Attachment::MAX_PENDING_PER_USER) {
            return sprintf('You already have %d uploads waiting: attach them or try again later.', Attachment::MAX_PENDING_PER_USER);
        }

        return null;
    }

    private function ticketFullMessage(): string
    {
        return sprintf('This ticket already has %d attached files.', Attachment::MAX_ATTACHED_PER_TICKET);
    }

    /**
     * The client file name, kept for display and the download name only: no
     * directory part, no control characters, at most 190 characters.
     */
    private function displayName(string $name): string
    {
        $clean = (string) preg_replace('/[\x00-\x1F\x7F]/u', '', basename(str_replace('\\', '/', $name)));

        return mb_substr($clean !== '' ? $clean : 'file', 0, 190);
    }
}
