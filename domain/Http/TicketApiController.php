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

use Middag\Demo\Helpdesk\Command\CreateTicketCommand;
use Middag\Demo\Helpdesk\Entity\Ticket;
use Middag\Demo\Helpdesk\Http\Dto\CreatedTicketResource;
use Middag\Demo\Helpdesk\Http\Dto\TicketDto;
use Middag\Demo\Helpdesk\Http\Middleware\ApiRequestIdMiddleware;
use Middag\Demo\Helpdesk\Http\Request\CreateTicketRequest;
use Middag\Demo\Helpdesk\Persistence\Repository\TicketRepository;
use Middag\Demo\Helpdesk\Security\AccessCapability;
use Middag\Framework\Form\EntitySourceRegistry;
use Middag\Framework\Http\Attribute\Auth;
use Middag\Framework\Http\Attribute\Middleware;
use Middag\Framework\Http\Contract\AuthenticatorInterface;
use Middag\Framework\Http\Controller\AbstractApiController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Help-desk JSON API — the framework's AbstractApiController ({success, data}).
 *
 * The entity-picker endpoints feed the ticket form's customer/assignee pickers
 * from the registered data-mapper sources; the option list rides under `data`
 * (the @middag-io/react picker unwraps `json.items ?? json.data ?? json`).
 * store() is the headless create path (validated request → sync dispatch → id).
 *
 * Login-gated by the class-level #[Auth(login: true)].
 */
#[Auth(capabilities: [AccessCapability::KEY])]
#[Middleware(ApiRequestIdMiddleware::class)]
final class TicketApiController extends AbstractApiController
{
    /** The only cross-origin caller allowed: the ui/ vite dev server. */
    public function __construct(
        private readonly MessageBusInterface $bus,
        private readonly EntitySourceRegistry $sources,
        private readonly TicketRepository $tickets,
        private readonly AuthenticatorInterface $auth,
    ) {}

    #[Route('/api/entities/customers', name: 'api.entities.customers', methods: ['GET'])]
    public function customers(): JsonResponse
    {
        \assert($this->request instanceof Request);

        $search = (string) $this->request->query->get('q', '');

        return $this->jsonResponse(['data' => $this->sources->resolve('helpdesk_customers', $search)]);
    }

    #[Route('/api/entities/agents', name: 'api.entities.agents', methods: ['GET'])]
    public function agents(): JsonResponse
    {
        \assert($this->request instanceof Request);

        $search = (string) $this->request->query->get('q', '');

        return $this->jsonResponse(['data' => $this->sources->resolve('helpdesk_agents', $search)]);
    }

    #[Route('/api/tickets', name: 'api.tickets.store', methods: ['POST'])]
    public function store(CreateTicketRequest $request): JsonResponse
    {
        $envelope = $this->bus->dispatch($this->commandFrom($request));

        return $this->created($this->resource((int) $envelope->last(HandledStamp::class)?->getResult()));
    }

    /**
     * The same create path as store(), validated through a typed DTO instead of a
     * rules()-array: #[MapRequestPayload] hydrates + validates TicketDto via its property
     * #[Assert] attributes before the action runs. Note commandFromDto() is cast-free
     * — the DTO already carries typed properties (the rules() path casts a loose array).
     */
    #[Route('/api/tickets/dto', name: 'api.tickets.store_dto', methods: ['POST'])]
    public function storeDto(#[MapRequestPayload] TicketDto $ticket): JsonResponse
    {
        $envelope = $this->bus->dispatch($this->commandFromDto($ticket));

        return $this->created($this->resource((int) $envelope->last(HandledStamp::class)?->getResult()));
    }

    private function commandFrom(CreateTicketRequest $request): CreateTicketCommand
    {
        $data = $request->validated();

        return new CreateTicketCommand(
            subject: (string) $data['subject'],
            body: isset($data['body']) && $data['body'] !== '' ? (string) $data['body'] : null,
            priority: (string) ($data['priority'] ?? 'normal'),
            channel: (string) ($data['channel'] ?? 'web'),
            customerId: (int) ($data['customer_id'] ?? 0),
            agentId: isset($data['agent_id']) && $data['agent_id'] !== '' ? (int) $data['agent_id'] : null,
            slaPolicyId: isset($data['sla_policy_id']) && $data['sla_policy_id'] !== '' ? (int) $data['sla_policy_id'] : null,
            tags: isset($data['tags']) && $data['tags'] !== '' ? (string) $data['tags'] : null,
            dueAt: isset($data['due_at']) && $data['due_at'] !== '' ? (strtotime((string) $data['due_at']) ?: null) : null,
            userId: (int) $this->auth->id(),
        );
    }

    private function commandFromDto(TicketDto $dto): CreateTicketCommand
    {
        return new CreateTicketCommand(
            subject: $dto->subject,
            body: $dto->body !== null && $dto->body !== '' ? $dto->body : null,
            priority: $dto->priority,
            channel: $dto->channel,
            customerId: $dto->customerId,
            agentId: $dto->agentId,
            slaPolicyId: $dto->slaPolicyId,
            tags: $dto->tags !== null && $dto->tags !== '' ? $dto->tags : null,
            dueAt: $dto->dueAt !== null && $dto->dueAt !== '' ? (strtotime($dto->dueAt) ?: null) : null,
            userId: (int) $this->auth->id(),
        );
    }

    /**
     * @return array{id: int, ref: ?string}
     */
    private function resource(int $id): array
    {
        $ticket = $this->tickets->find($id);

        return (new CreatedTicketResource($id, $ticket instanceof Ticket ? $ticket->ref : null))->toArray();
    }
}
