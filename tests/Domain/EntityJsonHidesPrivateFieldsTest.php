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

namespace Middag\Demo\Helpdesk\Tests\Domain;

use Middag\Demo\Helpdesk\Entity\Agent;
use Middag\Demo\Helpdesk\Entity\Attachment;
use Middag\Demo\Helpdesk\Entity\Comment;
use Middag\Demo\Helpdesk\Entity\Ticket;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The fields the models used to hide stay out of the JSON of the entities
 * that replaced them: toArray() still carries them for the mapper, but
 * jsonSerialize() does not.
 *
 * @internal
 */
#[CoversNothing]
final class EntityJsonHidesPrivateFieldsTest extends TestCase
{
    #[Test]
    public function aTicketHidesItsSatisfactionEscalationMarksAndUsers(): void
    {
        $ticket = new Ticket(id: 7, subject: 'Hidden', customerId: 1, satisfaction: 5, escalatedAt: 1_000, slaBreachedAt: 2_000, createdAt: 1, userId: 42, assigneeUserId: 43);

        $this->assertHidden(['satisfaction', 'escalated_at', 'sla_breached_at', 'user_id', 'assignee_user_id'], $ticket->toArray(), $this->json($ticket));
    }

    #[Test]
    public function aCommentHidesItsAuthorUser(): void
    {
        $comment = new Comment(id: 5, ticketId: 7, author: 'Ana', body: 'Hi', createdAt: 1, userId: 42);

        $this->assertHidden(['user_id'], $comment->toArray(), $this->json($comment));
    }

    #[Test]
    public function anAgentHidesItsSiteUser(): void
    {
        $agent = new Agent(id: 2, name: 'Bo', email: 'bo@example.test', userId: 42);

        $this->assertHidden(['user_id'], $agent->toArray(), $this->json($agent));
    }

    #[Test]
    public function anAttachmentHidesItsTokenAndUploader(): void
    {
        $attachment = new Attachment(id: 3, ticketId: 7, userId: 42, token: str_repeat('a', 32), name: 'log.txt', type: 'text/plain', size: 10);

        $this->assertHidden(['token', 'user_id'], $attachment->toArray(), $this->json($attachment));
    }

    /**
     * @param list<string>         $hidden
     * @param array<string, mixed> $record
     * @param array<string, mixed> $json
     */
    private function assertHidden(array $hidden, array $record, array $json): void
    {
        foreach ($hidden as $key) {
            self::assertArrayHasKey($key, $record, $key . ' still reaches the mapper');
            self::assertArrayNotHasKey($key, $json, $key . ' stays out of the JSON');
        }

        self::assertSame(array_diff_key($record, array_flip($hidden)), $json, 'every other field serializes');
    }

    /**
     * @return array<string, mixed>
     */
    private function json(Agent|Attachment|Comment|Ticket $entity): array
    {
        $decoded = json_decode(json_encode($entity, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);

        return $decoded;
    }
}
