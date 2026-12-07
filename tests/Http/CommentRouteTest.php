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

namespace Middag\Demo\Helpdesk\Tests\Http;

use Middag\Demo\Helpdesk\Persistence\Model\Comment;
use Middag\Demo\Helpdesk\Persistence\Model\Ticket;
use Middag\Demo\Helpdesk\Shell\Standalone\Persistence\UserRepository;
use Middag\Demo\Helpdesk\Shell\Standalone\Seed\UserSeeder;
use Middag\Demo\Helpdesk\Tests\Support\DemoTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;

/**
 * POST /tickets/{id}/comments: the guards before the controller (login, the
 * access capability, CSRF, validation, the id) and the stored comment.
 *
 * @internal
 */
#[CoversNothing]
final class CommentRouteTest extends DemoTestCase
{
    private const array JSON = ['HTTP_ACCEPT' => 'application/json'];

    private int $ticket;

    protected function setUp(): void
    {
        parent::setUp();

        $ticket = Ticket::query()->first();
        self::assertInstanceOf(Ticket::class, $ticket);
        $this->ticket = (int) $ticket->id;
    }

    #[Test]
    public function aSignedOutRequestIs401(): void
    {
        $this->signOut();

        $response = $this->handle('POST', $this->path(), ['body' => 'Signed out'], self::JSON);

        self::assertSame(401, $response->getStatusCode());
        self::assertSame('unauthorized', $this->json($response)['error']);
        self::assertSame(0, $this->comments('Signed out'));
    }

    #[Test]
    public function aLoginWithoutTheAccessCapabilityIs403(): void
    {
        $this->signOut();
        $this->signIn(UserSeeder::PLAIN_EMAIL);

        $response = $this->handle('POST', $this->path(), ['body' => 'No access'], self::JSON);

        self::assertSame(403, $response->getStatusCode());
        self::assertSame('forbidden', $this->json($response)['error']);
        self::assertSame(0, $this->comments('No access'));
    }

    #[Test]
    public function aRequestWithoutTheCsrfTokenIs403(): void
    {
        $response = $this->handle('POST', $this->path(), ['body' => 'No token'], self::JSON, [], false);

        self::assertSame(403, $response->getStatusCode());
        self::assertSame('csrf_token_mismatch', $this->json($response)['error']);
        self::assertSame(0, $this->comments('No token'));
    }

    #[Test]
    public function aBlankBodyIs422(): void
    {
        $before = $this->comments();
        $response = $this->handle('POST', $this->path(), ['body' => '   '], self::JSON);

        self::assertSame(422, $response->getStatusCode());
        self::assertSame('validation_failed', $this->json($response)['error']);
        self::assertSame($before, $this->comments());
    }

    #[Test]
    public function aBodyOverTheLimitIs422(): void
    {
        $before = $this->comments();
        $response = $this->handle('POST', $this->path(), ['body' => str_repeat('x', 2001)], self::JSON);

        self::assertSame(422, $response->getStatusCode());
        self::assertSame('validation_failed', $this->json($response)['error']);
        self::assertSame($before, $this->comments());
    }

    #[Test]
    public function anUnknownTicketIs404(): void
    {
        $response = $this->handle('POST', '/tickets/999999/comments', ['body' => 'Lost comment'], self::JSON);

        self::assertSame(404, $response->getStatusCode());
        self::assertSame('not_found', $this->json($response)['error']);
        self::assertSame(0, $this->comments('Lost comment'));
    }

    #[Test]
    public function theCommentIsStoredWithTheAuthorFromTheSession(): void
    {
        // The form carries no author: a forged one is an undeclared field.
        $response = $this->handle('POST', $this->path(), ['body' => 'Printer works again', 'author' => 'Forged'], self::JSON);

        self::assertSame(303, $response->getStatusCode());
        self::assertSame('/tickets/' . $this->ticket, $response->headers->get('Location'));

        $stored = Comment::query()->where('body', 'Printer works again')->get();
        self::assertCount(1, $stored);
        self::assertSame($this->ticket, $stored[0]->ticket_id);
        self::assertSame('Agent User', $stored[0]->author);
        self::assertFalse($stored[0]->is_internal);
        self::assertSame((int) $this->service(UserRepository::class)->findByEmail(UserSeeder::AGENT_EMAIL)?->getId(), $stored[0]->user_id, 'the author user is the signed-in one, kept for a privacy request');
        self::assertGreaterThan(0, $stored[0]->user_id);
    }

    protected function seedsHelpdesk(): bool
    {
        return true;
    }

    private function path(): string
    {
        return '/tickets/' . $this->ticket . '/comments';
    }

    /** Comments on the ticket, optionally only those with the body. */
    private function comments(?string $body = null): int
    {
        $query = Comment::query()->where('ticket_id', $this->ticket);

        return null === $body ? $query->count() : $query->where('body', $body)->count();
    }
}
