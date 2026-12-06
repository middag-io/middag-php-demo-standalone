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

namespace Middag\Demo\Helpdesk\Persistence\Repository;

use Middag\Framework\Database\Contract\ConnectionAdapterInterface;
use Symfony\Component\DependencyInjection\Attribute\Exclude;

/**
 * Every repository of the help desk over one connection, for the code that
 * runs outside the container (the seeders): it names the connection once,
 * here, so the seeders never reach the connection port themselves.
 */
#[Exclude]
final readonly class HelpdeskRepositories
{
    private function __construct(
        public AgentRepository $agents,
        public CustomerRepository $customers,
        public SlaPolicyRepository $slaPolicies,
        public TicketRepository $tickets,
        public CommentRepository $comments,
        public TagRepository $tags,
        public AttachmentRepository $attachments,
    ) {}

    public static function on(ConnectionAdapterInterface $connection): self
    {
        return new self(
            new AgentRepository($connection),
            new CustomerRepository($connection),
            new SlaPolicyRepository($connection),
            new TicketRepository($connection),
            new CommentRepository($connection),
            new TagRepository($connection),
            new AttachmentRepository($connection),
        );
    }
}
