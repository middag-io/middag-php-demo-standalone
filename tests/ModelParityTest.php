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

use Middag\Demo\Helpdesk\Entity\Attachment as AttachmentEntity;
use Middag\Demo\Helpdesk\Persistence\Model\Attachment;
use Middag\Demo\Helpdesk\Persistence\Model\Comment;
use Middag\Demo\Helpdesk\Persistence\Model\Tag;
use Middag\Demo\Helpdesk\Persistence\Model\Ticket;
use Middag\Demo\Helpdesk\Persistence\Model\TicketTag;
use Middag\Demo\Helpdesk\Persistence\Model\UnexpiredUploadScope;
use Middag\Demo\Helpdesk\Tests\Support\DemoTestCase;
use Middag\Framework\Persistence\Collection;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;

/**
 * The help-desk models behave like Eloquent models: a cancelable event, a
 * global scope, a cast, a Collection, `$hidden`, and mass assignment outside
 * `$fillable` dropped silently, as the framework's API-STABILITY.md section
 * "Model mass assignment" fixes.
 *
 * @internal
 */
#[CoversNothing]
final class ModelParityTest extends DemoTestCase
{
    #[Test]
    public function theSavingGuardCancelsATicketOutsideTheClosedLists(): void
    {
        $ticket = $this->ticket(['status' => 'archived']);

        self::assertFalse($ticket->save());
        self::assertNull($ticket->getKey());
        self::assertCount(0, Ticket::all());

        $ticket->status = 'open';
        self::assertTrue($ticket->save());
        self::assertCount(1, Ticket::all());
    }

    #[Test]
    public function theGlobalScopeHidesAnExpiredPendingUpload(): void
    {
        $ticket = $this->ticket();
        $ticket->save();
        $this->upload((int) $ticket->getKey(), AttachmentEntity::PENDING, time());
        $this->upload((int) $ticket->getKey(), AttachmentEntity::PENDING, time() - AttachmentEntity::PENDING_TTL - 60);
        $this->upload((int) $ticket->getKey(), AttachmentEntity::ATTACHED, time() - AttachmentEntity::PENDING_TTL - 60);

        self::assertSame(2, Attachment::query()->count());
        self::assertSame(3, Attachment::query()->withoutGlobalScope(UnexpiredUploadScope::class)->count());
    }

    #[Test]
    public function theCastTrimsTheCommentAuthor(): void
    {
        $ticket = $this->ticket();
        $ticket->save();

        $comment = new Comment(['ticket_id' => $ticket->getKey(), 'author' => '  Dana  ', 'body' => 'Hi', 'is_internal' => false, 'created_at' => time()]);
        $comment->save();

        self::assertSame('Dana', Comment::find((int) $comment->getKey())?->author);
    }

    #[Test]
    public function aQueryReturnsACollection(): void
    {
        foreach (['low', 'urgent', 'high'] as $priority) {
            $this->ticket(['priority' => $priority, 'subject' => $priority])->save();
        }

        $tickets = Ticket::query()->get();

        self::assertInstanceOf(Collection::class, $tickets);
        self::assertSame(['urgent', 'high'], $tickets->filter(static fn (Ticket $t): bool => \in_array($t->priority, ['high', 'urgent'], true))->pluck('subject')->values()->all());
    }

    #[Test]
    public function hiddenAttributesStayOutOfSerialization(): void
    {
        $ticket = $this->ticket(['satisfaction' => 5]);
        $ticket->save();

        $attachment = $this->upload((int) $ticket->getKey(), AttachmentEntity::ATTACHED, time());

        self::assertArrayNotHasKey('satisfaction', $ticket->toArray());
        self::assertSame(5, $ticket->satisfaction);
        self::assertArrayNotHasKey('token', $attachment->toArray());
        self::assertArrayNotHasKey('user_id', (array) $attachment->jsonSerialize());

        self::assertSame(['user_id'], (new Comment())->getHidden());
        self::assertArrayNotHasKey('user_id', $ticket->toArray());
        self::assertArrayNotHasKey('assignee_user_id', $ticket->toArray());

        foreach ([new Tag(), new TicketTag()] as $model) {
            self::assertSame([], $model->getHidden(), $model::class . ' declares $hidden');
        }
    }

    #[Test]
    public function massAssignmentOutsideFillableIsDropped(): void
    {
        $ticket = $this->ticket(['id' => 4242, 'password_hash' => 'x']);

        self::assertNull($ticket->getAttribute('id'));
        self::assertNull($ticket->getAttribute('password_hash'));
        self::assertTrue($ticket->save());
        self::assertNotSame(4242, $ticket->getKey());
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function ticket(array $attributes = []): Ticket
    {
        return new Ticket($attributes + ['subject' => 'Parity', 'status' => 'open', 'priority' => 'normal', 'channel' => 'web', 'customer_id' => 1, 'created_at' => time()]);
    }

    private function upload(int $ticketId, string $status, int $createdAt): Attachment
    {
        $attachment = new Attachment(['ticket_id' => $ticketId, 'user_id' => 1, 'token' => bin2hex(random_bytes(16)), 'name' => 'a.txt', 'type' => 'text/plain', 'size' => 1, 'status' => $status, 'created_at' => $createdAt]);
        $attachment->save();

        return $attachment;
    }
}
