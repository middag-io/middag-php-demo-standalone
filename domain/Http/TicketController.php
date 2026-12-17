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

use Closure;
use Middag\Demo\Helpdesk\Command\AddCommentCommand;
use Middag\Demo\Helpdesk\Command\CreateTicketCommand;
use Middag\Demo\Helpdesk\Command\TransitionTicketCommand;
use Middag\Demo\Helpdesk\Command\UpdateTicketCommand;
use Middag\Demo\Helpdesk\Entity\Comment;
use Middag\Demo\Helpdesk\Entity\SlaPolicy;
use Middag\Demo\Helpdesk\Entity\Tag;
use Middag\Demo\Helpdesk\Entity\Ticket;
use Middag\Demo\Helpdesk\Form\CommentForm;
use Middag\Demo\Helpdesk\Form\TicketForm;
use Middag\Demo\Helpdesk\Hook\TicketHooks;
use Middag\Demo\Helpdesk\Http\Concerns\GeneratesRouteTemplates;
use Middag\Demo\Helpdesk\Http\Concerns\RendersPages;
use Middag\Demo\Helpdesk\Http\Dto\TicketQueueParams;
use Middag\Demo\Helpdesk\Http\Request\AddCommentRequest;
use Middag\Demo\Helpdesk\Http\Request\CreateTicketRequest;
use Middag\Demo\Helpdesk\Persistence\Repository\AgentRepository;
use Middag\Demo\Helpdesk\Persistence\Repository\CustomerRepository;
use Middag\Demo\Helpdesk\Persistence\Repository\SlaPolicyRepository;
use Middag\Demo\Helpdesk\Persistence\Repository\TicketRepository;
use Middag\Demo\Helpdesk\Security\AccessCapability;
use Middag\Demo\Helpdesk\Translation\HelpdeskMessages;
use Middag\Framework\Form\Renderer\RendererRegistry;
use Middag\Framework\Http\Attribute\Auth;
use Middag\Framework\Http\Contract\AuthenticatorInterface;
use Middag\Framework\Http\Controller\AbstractController;
use Middag\Framework\Http\Inertia\InertiaResponse;
use Middag\Framework\Persistence\Contract\EntityInterface;
use Middag\Framework\Shared\Util\Arr;
use Middag\Framework\Shared\Util\Inflector;
use Middag\Framework\Shared\ValueObject\Uuid;
use Middag\Ui\Action\Action;
use Middag\Ui\Action\ActionResult;
use Middag\Ui\Action\ActionTarget;
use Middag\Ui\Action\Confirmation;
use Middag\Ui\Block\BlockBuilder;
use Middag\Ui\Form\Contract\FormSchemaNodeInterface;
use Middag\Ui\Form\FormFieldNode;
use Middag\Ui\Form\FormGroupNode;
use Middag\Ui\Form\FormSectionNode;
use Middag\Ui\Navigation\Contract\BreadcrumbListBuilderInterface;
use Middag\Ui\Page\PageBuilder;
use Middag\Ui\Page\Tab;
use Middag\Ui\Region\RegionBuilder;
use Middag\Ui\Shared\Enum\ActionIntent;
use Middag\Ui\Shared\Enum\HttpMethod;
use Middag\Ui\Shared\Enum\NotificationLevel;
use Middag\Ui\Shared\Enum\RenderTarget;
use Middag\Ui\Shared\Enum\Size;
use Middag\Ui\Shared\ValueObject\Notification;
use Middag\Ui\Table\FilterDefinition;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Help-desk ticket UI — contract-driven via middag-io/ui, rendered by.
 *
 * @middag-io/react from `props.contract` (see {@see RendersPages}).
 *
 * Proves dual-ORM reads in ONE request: tickets come from the active-record
 * {@see Ticket} model, while the customer/agent display names are resolved through
 * the data-mapper {@see CustomerRepository}/{@see AgentRepository}. The list table
 * is hand-built with `variant`-keyed columns (status/rich_status/timestamp cells) —
 * the renderer the React DenseTableBlock selects by column `variant`. It stays
 * hand-built because it also carries the host-registered `tag_chips` cell, which
 * is not a ColumnVariant; the agents index is the CrudBuilder page.
 *
 * Login-gated by the class-level #[Auth(login: true)].
 */
#[Auth(capabilities: [AccessCapability::KEY])]
final class TicketController extends AbstractController
{
    use GeneratesRouteTemplates;

    use RendersPages;

    /**
     * The guided ticket-create wizard. The React wizard is layout-only (StepIndicator
     * chrome + footer; no client step state machine), so the partial is held in the
     * session and the controller drives each step. Step 1 carries the required core
     * (validated by CreateTicketRequest); step 2 the optional schedule fields.
     */
    private const array WIZARD_STEPS = [
        1 => ['label' => 'Ticket', 'section' => TicketForm::SECTION_TICKET],
        2 => ['label' => 'Schedule', 'section' => TicketForm::SECTION_SCHEDULE],
    ];

    private const string WIZARD_SESSION = 'ticket_wizard';

    public function __construct(
        private readonly MessageBusInterface $bus,
        private readonly RendererRegistry $renderers,
        private readonly TicketForm $form,
        private readonly CustomerRepository $customers,
        private readonly AgentRepository $agents,
        private readonly SlaPolicyRepository $slas,
        private readonly HelpdeskMessages $messages,
        private readonly AuthenticatorInterface $auth,
        private readonly CommentForm $commentForm,
        private readonly TicketRepository $tickets,
    ) {}

    /**
     * A `tickets` parameter that is not a map is a malformed request: 400, as
     * the agent roster answers an `agents` parameter that is not a map
     * (Symfony's default for #[MapQueryString] is 404).
     */
    #[Route('/tickets', name: 'tickets.index', methods: ['GET'])]
    public function index(#[MapQueryString(validationFailedStatusCode: Response::HTTP_BAD_REQUEST)] TicketQueueParams $params = new TicketQueueParams()): InertiaResponse
    {
        $customerNames = $this->idLabelMap($this->customers->latest());
        $agentNames = $this->idLabelMap($this->agents->latest());

        // The metric cards count the whole queue; the table shows one server page.
        $queue = TicketQueueQuery::fromState($params->state());
        $page = $this->tickets->queuePage($queue->filters, $queue->search, $queue->sortColumn(), $queue->direction, $queue->page, $queue->perPage);
        // A page past the last one (a deep link after rows went away) shows the last page.
        $clamped = $queue->withinTotal($page['total']);
        if ($clamped !== $queue) {
            $queue = $clamped;
            $page = $this->tickets->queuePage($queue->filters, $queue->search, $queue->sortColumn(), $queue->direction, $queue->page, $queue->perPage);
        }
        $tickets = $this->tickets->findAll();
        $pageTickets = $page['tickets'];

        // The queue table is the cell-renderer showcase: each column's `variant`
        // selects the React cell, so the row VALUES are shaped per cell — a plain
        // string for `status`, the {label,tone,icon} object for `rich_status`,
        // an {text,sublabel} object for `annotated`, a [{label,href}] list for
        // the custom `tag_chips` cell, and a unix int for `timestamp`.
        $rows = array_map(
            function (Ticket $t) use ($customerNames, $agentNames): array {
                $tags = $t->tags !== null && $t->tags !== '' ? explode(',', (string) $t->tags) : [];

                return [
                    'id' => (int) $t->getId(),
                    'subject' => (string) $t->subject,
                    'status' => (string) $t->status,
                    'priority' => [
                        'label' => ucfirst((string) $t->priority),
                        'tone' => $this->priorityTone((string) $t->priority),
                        'icon' => $this->priorityIcon((string) $t->priority),
                    ],
                    'channel' => (string) $t->channel,
                    'customer' => $customerNames[(int) $t->customerId] ?? '—',
                    'assignee' => [
                        'text' => $t->agentId !== null ? ($agentNames[(int) $t->agentId] ?? '—') : 'Unassigned',
                        'sublabel' => $t->agentId !== null ? 'assigned' : 'unassigned',
                    ],
                    // the custom tag_chips cell renders each {label, href} as a
                    // labelled pill that links to the list filtered by that tag.
                    'tags' => array_map(
                        fn (string $tag): array => [
                            'label' => trim($tag),
                            'href' => $this->generateUrl('tickets.index', [TicketQueueQuery::KEY => ['search' => trim($tag)]]),
                        ],
                        $tags,
                    ),
                    'created' => (int) $t->createdAt,
                ];
            },
            $pageTickets,
        );

        $open = array_filter($tickets, static fn (Ticket $t): bool => !in_array((string) $t->status, ['resolved', 'closed'], true));
        $urgent = array_filter($tickets, static fn (Ticket $t): bool => in_array((string) $t->priority, ['high', 'urgent'], true));

        $contract = PageBuilder::page('demo.tickets')
            ->shell('basic')
            ->layout('dashboard')
            ->title('Tickets')
            ->subtitle('Help-desk queue — active-record tickets, data-mapper customer/agent names')
            // The create wizard had no UI entry point (only reachable by typing
            // /tickets/new). Now that BasicShell renders page.actions, surface it.
            ->actions([
                PageBuilder::action('new', 'New ticket', ActionTarget::link($this->generateUrl('tickets.new')), ActionIntent::Primary, 'plus'),
            ])
            // metrics region → StatRow grid (dashboard layout); keeps the cards out of
            // `content` so they are not double-wrapped in a per-block Card.
            ->region('metrics', function (RegionBuilder $region) use ($tickets, $open, $urgent): void {
                $region->metricCard('total', count($tickets), 'Total tickets', icon: 'inbox');
                $region->metricCard('open', count($open), 'Open', icon: 'folder-open');
                $region->metricCard('urgent', count($urgent), 'High / urgent', icon: 'flame');
            })
            ->region('content', function (RegionBuilder $region) use ($rows, $queue, $page): void {
                // Hand-built columns keyed by `variant` — the cell renderer the React
                // DenseTableBlock selects per column. Exercises status, rich_status,
                // annotated, the custom tag_chips and timestamp cells in one table.
                $region->denseTable(TicketQueueQuery::KEY, [
                    ['key' => 'subject', 'label' => 'Subject', 'sortable' => true],
                    ['key' => 'status', 'label' => 'Status', 'variant' => 'status', 'sortable' => true],
                    ['key' => 'priority', 'label' => 'Priority', 'variant' => 'rich_status'],
                    ['key' => 'channel', 'label' => 'Channel', 'sortable' => true],
                    ['key' => 'customer', 'label' => 'Customer'],
                    ['key' => 'assignee', 'label' => 'Assignee', 'variant' => 'annotated'],
                    ['key' => 'tags', 'label' => 'Tags', 'variant' => 'tag_chips'],
                    ['key' => 'created', 'label' => 'Created', 'variant' => 'timestamp', 'timestampFormat' => 'date', 'sortable' => true],
                ], $rows, [
                    'rowHref' => $this->routeTemplate('tickets.show'),
                    // Server mode: the table keeps page, per_page, sort, direction,
                    // search and filter[...] under its block key in the query
                    // string (tickets[page]...), and TicketQueueQuery answers
                    // with one filtered, sorted page.
                    'pagination' => $queue->pagination($page['total'])->jsonSerialize(),
                    'sort' => ['column' => $queue->sort, 'direction' => $queue->direction],
                    'filters' => [
                        'available' => array_map(
                            static fn (FilterDefinition $filter): array => $filter->jsonSerialize(),
                            TicketQueueQuery::filterDefinitions(),
                        ),
                        'applied' => $queue->appliedFilters(),
                    ],
                    'searchPlaceholder' => 'Search subject or tag',
                ], [
                    // The table reloads with an Inertia partial reload of this key.
                    // The page data lives under the single `contract` prop, so the
                    // reload asks for `contract`, not for the block key.
                    'partialReloadKey' => 'contract',
                ]);
            })
            ->build();

        return $this->page($contract);
    }

    /**
     * Ticket detail — the rich-block showcase + an aside region (sidebar layout).
     *
     * Proves the blocks the list/form pages don't: a status_strip of the status
     * lifecycle, and a tabs block grouping a detail_panel (fields), an
     * activity_timeline (the comment feed; the comment body rides in `action`
     * because the React block does not render `detail`), and a markdown_panel (the
     * SLA policy joined the data-mapper way).
     */
    #[Route('/tickets/{id}', name: 'tickets.show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(int $id): InertiaResponse
    {
        $ticket = $this->tickets->get($id);

        $customerNames = $this->idLabelMap($this->customers->latest());
        $agentNames = $this->idLabelMap($this->agents->latest());

        $comments = $this->tickets->comments($id);
        $tags = $this->tickets->tags($id);
        $opening = $this->tickets->openingComment($id);

        $customer = $customerNames[(int) $ticket->customerId] ?? '—';
        $assignee = $ticket->agentId !== null ? ($agentNames[(int) $ticket->agentId] ?? '—') : 'Unassigned';

        // detail_panel: one section of scalar fields (value is string|number|null).
        $section = [
            'id' => 'summary',
            'title' => 'Ticket details',
            'fields' => [
                ['key' => 'ref', 'label' => 'Reference', 'value' => Uuid::tryVisualId($ticket->ref)],
                ['key' => 'subject', 'label' => 'Subject', 'value' => (string) $ticket->subject],
                ['key' => 'status', 'label' => 'Status', 'value' => (string) $ticket->status],
                ['key' => 'priority', 'label' => 'Priority', 'value' => (string) $ticket->priority],
                ['key' => 'channel', 'label' => 'Channel', 'value' => (string) $ticket->channel],
                ['key' => 'customer', 'label' => 'Reporter', 'value' => $customer],
                ['key' => 'agent', 'label' => 'Assignee', 'value' => $assignee],
                ['key' => 'tags', 'label' => 'Tags', 'value' => $tags !== [] ? implode(', ', array_map(static fn (Tag $tag): string => $tag->name, $tags)) : null],
                ['key' => 'opened_by', 'label' => 'Opened by', 'value' => $opening instanceof Comment && !$opening->isDeleted() ? $opening->author : null],
                ['key' => 'created', 'label' => 'Created', 'value' => $ticket->createdAt ? date('Y-m-d H:i', (int) $ticket->createdAt) : null],
                ['key' => 'resolved', 'label' => 'Resolved', 'value' => $ticket->resolvedAt ? date('Y-m-d H:i', (int) $ticket->resolvedAt) : null],
                ['key' => 'satisfaction', 'label' => 'CSAT', 'value' => $ticket->satisfaction !== null ? (int) $ticket->satisfaction : null],
            ],
        ];

        // activity_timeline: the comment body rides in `action` (the React block
        // renders actor + action + timestamp, not `detail`). timestamp = unix seconds.
        $entries = array_map(
            fn (Comment $c): array => [
                'id' => (string) $c->getId(),
                'actor' => $c->isDeleted() ? $this->messages->text('comment_deleted_actor', 'Deleted user') : $c->author,
                'action' => $c->isDeleted() ? $this->messages->text('comment_deleted', 'This comment was deleted.') : ($c->isInternal ? '🔒 ' : '') . $c->body,
                'icon' => $c->isInternal ? 'lock' : 'message-circle',
                'tone' => $c->isInternal ? 'warning' : 'info',
                'timestamp' => (int) $c->createdAt,
            ],
            $comments,
        );

        $sla = $ticket->slaPolicyId !== null ? $this->slas->find((int) $ticket->slaPolicyId) : null;
        $commentSchema = $this->renderers->get(RenderTarget::Props)->render($this->commentForm)->props['schema'] ?? [];

        $contract = PageBuilder::page('demo.tickets.show')
            ->shell('basic')
            ->layout('sidebar')
            ->title('#' . $id . ' · ' . $ticket->subject)
            ->subtitle('Ticket detail — status lifecycle + tabbed detail/activity/SLA')
            ->breadcrumbs(function (BreadcrumbListBuilderInterface $trail) use ($id): void {
                // Inflector::title() turns the entity name into its list title ("Tickets").
                $trail->item(Inflector::title('ticket'), $this->generateUrl('tickets.index'))->current('#' . $id);
            })
            ->actions(array_values(array_filter([
                PageBuilder::action('edit', 'Edit', ActionTarget::link($this->generateUrl('tickets.edit', ['id' => $id])), ActionIntent::Primary, 'pencil'),
                $ticket->status !== 'closed' ? $this->closeAction($id) : null,
                $this->statusGuideAction(),
                PageBuilder::action('attachments', 'Attachments', ActionTarget::link($this->generateUrl('tickets.attachments', ['id' => $id])), ActionIntent::Secondary, 'paperclip'),
                PageBuilder::action('back', 'All tickets', ActionTarget::link($this->generateUrl('tickets.index')), ActionIntent::Secondary, 'arrow-left'),
            ])))
            // sidebar layout renders the `main` + `aside` regions (not `content`).
            ->region('main', function (RegionBuilder $region) use ($id, $ticket, $section, $entries, $sla, $commentSchema): void {
                // status_strip: the ticket's place in the status lifecycle, one
                // item per state; the current state is highlighted.
                $region->statusStrip('state', $this->lifecycleItems((string) $ticket->status));

                // tabs: each Tab nests BlockBuilder statics.
                $region->tabs('tabs', [
                    new Tab('details', 'Details', [
                        BlockBuilder::detailPanel('detail', [$section]),
                    ]),
                    new Tab('activity', 'Activity', [
                        BlockBuilder::activityTimeline('activity', [
                            ['label' => 'Comments', 'entries' => $entries],
                        ]),
                        // The comment form posts to tickets.comments.store.
                        BlockBuilder::formPanel('comment', $this->generateUrl('tickets.comments.store', ['id' => $id]), 'POST', $commentSchema, [], null, [
                            'meta' => ['submitLabel' => 'Add comment'],
                        ]),
                    ]),
                    new Tab('sla', 'SLA', [
                        BlockBuilder::markdownPanel('sla', $this->slaMarkdown($ticket, $sla)),
                    ]),
                ]);
            })
            ->region('aside', function (RegionBuilder $region) use ($ticket, $entries): void {
                $region->metricCard('comments', count($entries), 'Comments', icon: 'messages-square');
                $region->metricCard('priority', ucfirst((string) $ticket->priority), 'Priority', icon: 'flame');
            })
            ->build();

        return $this->page($contract);
    }

    /**
     * Ticket create — a guided wizard (the `wizard` layout). Renders one step at a
     * time (?step), driven server-side: StepIndicator chrome comes from layout.meta,
     * the current step's fields are a filtered form_panel, and the partial is carried
     * in the session between steps. Step 1 POSTs to wizardStore (validated + advance);
     * step 2 POSTs to wizardConfirm (merge + create).
     */
    #[Route('/tickets/new', name: 'tickets.new', methods: ['GET'])]
    public function newTicket(): InertiaResponse|Response
    {
        $session = $this->session();
        $step = $this->currentStep();

        // Guard: reaching step 2 without a saved step-1 partial restarts the wizard.
        if ($step === 2 && !$session->has(self::WIZARD_SESSION)) {
            return $this->redirectToRoute('tickets.new', ['step' => 1], Response::HTTP_SEE_OTHER);
        }

        $form = $this->renderers->get(RenderTarget::Props)->render($this->form)->props;
        // The saved step-1 partial wins over the form defaults, except where it is null.
        $values = Arr::mergePreferNonNull($form['values'] ?? [], (array) ($session->get(self::WIZARD_SESSION) ?? []));
        $schema = $this->sectionFor($form['schema'] ?? [], self::WIZARD_STEPS[$step]['section']);

        // Step 1 → wizardStore (validates + advances); step 2 → wizardConfirm (creates).
        $action = $this->generateUrl($step === 1 ? 'tickets.wizard.store' : 'tickets.wizard.confirm');
        // Footer holds only Back (step 2 → step 1). The form_panel itself carries the
        // primary submit (Continue/Create) and Cancel, so step 1 needs no footer —
        // avoids the duplicate Cancel the older two-footer wiring produced.
        $footer = $step > 1
            ? [PageBuilder::action('back', 'Back', ActionTarget::link($this->generateUrl('tickets.new', ['step' => $step - 1])), ActionIntent::Secondary, 'arrow-left')]
            : [];
        // The submit advances on step 1 and creates on step 2; Cancel abandons to
        // the queue. Labels ride in form_panel meta (read by the React block).
        $submitLabel = $step === 1 ? 'Continue' : 'Create ticket';
        // Step 1 validates client-side (required core: subject/customer/...). Step 2
        // is server-validated: its fields are all optional + nullable and the client
        // Zod builds optional select/date as z.string() (rejects the renderer's null
        // defaults), which would wrongly block submit. wizardConfirm is the real gate.
        $validation = $step === 1 ? 'both' : 'server';
        $cancelHref = $this->generateUrl('tickets.index');

        $contract = PageBuilder::page('demo.tickets.create')
            ->shell('basic')
            ->layout('wizard')
            ->title('New ticket')
            ->subtitle('Guided create — the wizard layout (StepIndicator + footer); server-driven stepping with the partial held in session')
            ->meta([
                'steps' => $this->stepIndicator($step),
                'actions' => $footer,
            ])
            ->region('content', function (RegionBuilder $region) use ($action, $schema, $values, $submitLabel, $validation, $cancelHref): void {
                $region->formPanel('ticket_form', $action, 'POST', $schema, $values, null, [
                    'meta' => ['validation' => $validation, 'submitLabel' => $submitLabel, 'cancelLabel' => 'Cancel', 'cancelHref' => $cancelHref],
                ]);
            })
            ->build();

        return $this->page($contract);
    }

    /** Direct (single-shot) create — POST /tickets. Still used by the API/tests. */
    #[Route('/tickets', name: 'tickets.store', methods: ['POST'])]
    public function store(CreateTicketRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $this->dispatchCreate($data);
        $this->flashCreated($data);

        return $this->redirectToRoute('tickets.index', [], Response::HTTP_SEE_OTHER);
    }

    /**
     * Wizard step 1 → validated by CreateTicketRequest (the required core; the
     * nullable schedule fields are simply absent from this step's POST). Stash the
     * validated core in the session and advance to step 2.
     */
    #[Route('/tickets/new', name: 'tickets.wizard.store', methods: ['POST'])]
    public function wizardStore(CreateTicketRequest $request): RedirectResponse
    {
        $this->session()->set(self::WIZARD_SESSION, $request->validated());

        return $this->redirectToRoute('tickets.new', ['step' => 2], Response::HTTP_SEE_OTHER);
    }

    /**
     * Wizard step 2 (final) → merge the optional schedule fields onto the
     * session-held core, then create. No re-validation: the required core was
     * validated at step 1 and the schedule fields are all nullable.
     */
    #[Route('/tickets/new/confirm', name: 'tickets.wizard.confirm', methods: ['POST'])]
    public function wizardConfirm(): RedirectResponse
    {
        $session = $this->session();
        $core = (array) ($session->get(self::WIZARD_SESSION) ?? []);
        if ($core === []) {
            return $this->redirectToRoute('tickets.new', ['step' => 1], Response::HTTP_SEE_OTHER);
        }

        $payload = $this->request?->getPayload()->all() ?? [];
        $data = array_merge($core, [
            'sla_policy_id' => $payload['sla_policy_id'] ?? null,
            'tags' => $payload['tags'] ?? null,
            'due_at' => $payload['due_at'] ?? null,
        ]);
        $this->dispatchCreate($data);

        $session->remove(self::WIZARD_SESSION);
        $this->flashCreated($data);

        return $this->redirectToRoute('tickets.index', [], Response::HTTP_SEE_OTHER);
    }

    #[Route('/tickets/{id}/edit', name: 'tickets.edit', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function edit(int $id): InertiaResponse
    {
        $ticket = $this->tickets->get($id);
        $form = $this->renderers->get(RenderTarget::Props)->render($this->form)->props;

        // Inject the selected entity labels so the async entity_picker renders the
        // current customer/assignee on load. The picker only carries the id, and
        // its option list is empty until the user searches → the field would show
        // blank on edit. initialOption seeds the displayed label (the React field
        // splices it into the option list until live results arrive).
        $customerNames = $this->idLabelMap($this->customers->latest());
        $agentNames = $this->idLabelMap($this->agents->latest());
        $schema = self::mapFieldNodes(
            $form['schema'] ?? [],
            static function (FormFieldNode $node) use ($ticket, $customerNames, $agentNames): FormFieldNode {
                $props = $node->props;
                if ($node->key === 'customer_id') {
                    $props['initialOption'] = [
                        'value' => (string) $ticket->customerId,
                        'label' => $customerNames[(int) $ticket->customerId] ?? ('#' . $ticket->customerId),
                    ];
                } elseif ($node->key === 'agent_id' && $ticket->agentId !== null) {
                    $props['initialOption'] = [
                        'value' => (string) $ticket->agentId,
                        'label' => $agentNames[(int) $ticket->agentId] ?? ('#' . $ticket->agentId),
                    ];
                }

                return new FormFieldNode($node->key, $node->component, $props);
            },
        );

        // Seed schema defaults, then override with the ticket's stored fields
        // (entity_picker values are the related id as a string; '' when unset).
        $values = array_merge($form['values'] ?? [], [
            'subject' => (string) $ticket->subject,
            'body' => $ticket->body !== null ? (string) $ticket->body : null,
            'channel' => (string) $ticket->channel,
            'priority' => (string) $ticket->priority,
            'customer_id' => (string) $ticket->customerId,
            'agent_id' => $ticket->agentId !== null ? (string) $ticket->agentId : '',
            'sla_policy_id' => $ticket->slaPolicyId !== null ? (string) $ticket->slaPolicyId : '',
            'tags' => $ticket->tags !== null ? (string) $ticket->tags : null,
            'due_at' => $ticket->dueAt ? date('Y-m-d', (int) $ticket->dueAt) : null,
        ]);

        $contract = PageBuilder::page('demo.tickets.edit')
            ->shell('basic')
            ->title('Edit ticket #' . $id)
            ->subtitle('Update — the prefilled form_panel submits with PUT')
            ->actions([
                PageBuilder::action('back', 'All tickets', ActionTarget::link($this->generateUrl('tickets.index')), ActionIntent::Secondary, 'arrow-left'),
            ])
            ->region('content', function (RegionBuilder $region) use ($schema, $values, $id): void {
                $region->formPanel('ticket_form', $this->generateUrl('tickets.update', ['id' => $id]), 'PUT', $schema, $values);
            })
            ->build();

        return $this->page($contract);
    }

    #[Route('/tickets/{id}', name: 'tickets.update', requirements: ['id' => '\d+'], methods: ['PUT', 'PATCH'])]
    public function update(int $id, CreateTicketRequest $request): RedirectResponse
    {
        $data = $request->validated();

        // The customer is set at creation; UpdateTicketCommand intentionally omits it.
        // Status moves go through TransitionTicketCommand, not here.
        $this->bus->dispatch(new UpdateTicketCommand(
            id: $id,
            subject: (string) $data['subject'],
            body: isset($data['body']) && $data['body'] !== '' ? (string) $data['body'] : null,
            priority: (string) ($data['priority'] ?? 'normal'),
            channel: (string) ($data['channel'] ?? 'web'),
            agentId: isset($data['agent_id']) && $data['agent_id'] !== '' ? (int) $data['agent_id'] : null,
            slaPolicyId: isset($data['sla_policy_id']) && $data['sla_policy_id'] !== '' ? (int) $data['sla_policy_id'] : null,
            tags: isset($data['tags']) && $data['tags'] !== '' ? (string) $data['tags'] : null,
        ));

        $this->flash('success', $this->messages->text('ticket_updated', 'Ticket updated.'));

        return $this->redirectToRoute('tickets.index', [], Response::HTTP_SEE_OTHER);
    }

    /**
     * SLA tab markdown — the policy reached the data-mapper way (SlaPolicyRepository),
     * rendered alongside the ticket's own due/resolved timestamps.
     */
    /**
     * POST /tickets/{id}/close — the "Close ticket" action. A browser gets the
     * flash and a redirect back to the detail; a JSON client gets an ActionResult.
     */
    #[Route('/tickets/{id}/close', name: 'tickets.close', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function close(int $id): Response
    {
        \assert($this->request instanceof Request);

        $this->tickets->get($id);
        $this->bus->dispatch(new TransitionTicketCommand($id, 'closed'));

        if (in_array('application/json', $this->request->getAcceptableContentTypes(), true)) {
            return new JsonResponse(new ActionResult(
                success: true,
                notifications: [new Notification(NotificationLevel::Success, $this->messages->text('ticket_closed', 'Ticket closed.'))],
                redirect: $this->generateUrl('tickets.show', ['id' => $id]),
            ));
        }

        $this->flash('success', $this->messages->text('ticket_closed', 'Ticket closed.'));

        return $this->redirectToRoute('tickets.show', ['id' => $id], Response::HTTP_SEE_OTHER);
    }

    /**
     * POST /tickets/{id}/comments — append a public comment by the signed-in
     * user. AddCommentRequest validates the body (a JSON client gets the 422
     * envelope, an Inertia visit the field error); a browser gets the flash and
     * a redirect back to the detail.
     */
    #[Route('/tickets/{id}/comments', name: 'tickets.comments.store', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function comment(int $id, AddCommentRequest $request): RedirectResponse
    {
        $this->tickets->get($id);
        $record = $this->auth->user();
        $attributes = \is_array($record) && \is_array($record['attributes'] ?? null) ? $record['attributes'] : [];
        $author = (string) ($attributes['name'] ?? '');

        $this->bus->dispatch(new AddCommentCommand($id, $author !== '' ? $author : 'Agent', (string) $request->validated()['body'], userId: (int) $this->auth->id()));
        $this->flash('success', $this->messages->text('comment_added', 'Comment added.'));

        return $this->redirectToRoute('tickets.show', ['id' => $id], Response::HTTP_SEE_OTHER);
    }

    /**
     * Close is a request action (POST, no page of its own) behind a confirmation.
     */
    private function closeAction(int $id): Action
    {
        return new Action(
            id: 'close',
            label: 'Close ticket',
            target: ActionTarget::request($this->generateUrl('tickets.close', ['id' => $id]), HttpMethod::Post),
            intent: ActionIntent::Danger,
            icon: 'circle-check',
            confirmation: new Confirmation('Close this ticket?', 'The ticket moves to closed. You can reopen it from the edit form.', 'Close ticket', intent: ActionIntent::Danger),
        );
    }

    /**
     * The status guide opens in a small modal: content the reader glances at
     * without leaving the ticket, so it carries its blocks instead of a URL.
     */
    private function statusGuideAction(): Action
    {
        $lines = array_map(static fn (string $status): string => '- **' . ucfirst($status) . '**', Ticket::STATUSES);

        return PageBuilder::action(
            'status-guide',
            'Status guide',
            ActionTarget::modal(
                [BlockBuilder::markdownPanel('status_guide', "A ticket moves through these states, in order:\n\n" . implode("\n", $lines))],
                'Ticket statuses',
                Size::Small,
            ),
            ActionIntent::Secondary,
            'circle-help',
        );
    }

    /**
     * One status_strip item per lifecycle state: states before the current one are
     * done, the current one is highlighted, later ones are pending.
     *
     * @return list<array{key: string, label: string, value: string, tone: string}>
     */
    private function lifecycleItems(string $current): array
    {
        $position = array_search($current, Ticket::STATUSES, true);
        $position = $position === false ? -1 : $position;

        $items = [];

        foreach (Ticket::STATUSES as $index => $status) {
            [$value, $tone] = match (true) {
                $index < $position => ['Done', 'success'],
                $index === $position => ['Current', 'info'],
                default => ['Pending', 'neutral'],
            };
            $items[] = ['key' => $status, 'label' => ucfirst($status), 'value' => $value, 'tone' => $tone];
        }

        return $items;
    }

    private function slaMarkdown(Ticket $ticket, ?SlaPolicy $sla): string
    {
        $due = $ticket->dueAt ? date('Y-m-d H:i', (int) $ticket->dueAt) : '—';
        $resolved = $ticket->resolvedAt ? date('Y-m-d H:i', (int) $ticket->resolvedAt) : 'not yet';

        if (!$sla instanceof SlaPolicy) {
            return "### SLA\n\nNo SLA policy assigned.\n\n- **Due:** {$due}\n- **Resolved:** {$resolved}";
        }

        $p = $sla->toArray();

        return "### {$p['name']}\n\n"
            . sprintf('- **Priority tier:** %s%s', $p['priority'], PHP_EOL)
            . "- **Response target:** {$p['response_minutes']} min\n"
            . "- **Resolution target:** {$p['resolution_minutes']} min\n"
            . sprintf('- **Due:** %s%s', $due, PHP_EOL)
            . ('- **Resolved:** ' . $resolved);
    }

    /**
     * Dispatch a CreateTicketCommand from a validated/merged data bag — shared by the
     * direct store() and the wizard's final step.
     *
     * @param array<string, mixed> $data
     */
    private function dispatchCreate(array $data): void
    {
        $this->bus->dispatch(new CreateTicketCommand(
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
        ));
    }

    /**
     * The flash of a create: "Ticket created." and, for a priority that
     * TicketHooks escalates, a second success message about the queued
     * escalation, so one visit can carry two messages of the same level.
     *
     * @param array<string, mixed> $data
     */
    private function flashCreated(array $data): void
    {
        $this->flash('success', $this->messages->text('ticket_created', 'Ticket created.'));

        if (\in_array((string) ($data['priority'] ?? ''), TicketHooks::ESCALATE_PRIORITIES, true)) {
            $this->flash('success', $this->messages->text('escalation_queued', 'SLA escalation queued for a supervisor.'));
        }
    }

    /** The session of the current request, which holds the wizard partial. */
    private function session(): SessionInterface
    {
        \assert($this->request instanceof Request);

        return $this->request->getSession();
    }

    /** Current wizard step from ?step, clamped to a defined step (default 1). */
    private function currentStep(): int
    {
        $step = (int) ($this->request?->query->get('step') ?? 1);

        return isset(self::WIZARD_STEPS[$step]) ? $step : 1;
    }

    /**
     * StepIndicator items for layout.meta.steps — exactly one 'active'.
     *
     * @return list<array{label: string, status: string}>
     */
    private function stepIndicator(int $current): array
    {
        $items = [];
        foreach (self::WIZARD_STEPS as $n => $def) {
            $items[] = [
                'label' => $def['label'],
                'status' => $n < $current ? 'completed' : ($n === $current ? 'active' : 'pending'),
            ];
        }

        return $items;
    }

    /**
     * Keep only the rendered section node of a wizard step (matched by its `id`).
     *
     * @param list<FormSchemaNodeInterface> $schema
     *
     * @return list<FormSchemaNodeInterface>
     */
    private function sectionFor(array $schema, string $section): array
    {
        return array_values(array_filter(
            $schema,
            static fn (FormSchemaNodeInterface $node): bool => $node instanceof FormSectionNode && $node->id === $section,
        ));
    }

    /**
     * Apply $map to every field node of a rendered schema, recursing into the
     * section and group nodes that hold them. Returns new nodes; the input is untouched.
     *
     * @param list<FormSchemaNodeInterface>         $schema
     * @param Closure(FormFieldNode): FormFieldNode $map
     *
     * @return list<FormSchemaNodeInterface>
     */
    private static function mapFieldNodes(array $schema, Closure $map): array
    {
        return array_map(
            static fn (FormSchemaNodeInterface $node): FormSchemaNodeInterface => match (true) {
                $node instanceof FormFieldNode => $map->__invoke($node),
                $node instanceof FormSectionNode => new FormSectionNode($node->id, $node->label, self::mapFieldNodes(array_values($node->children), $map), $node->defaultCollapsed),
                $node instanceof FormGroupNode => new FormGroupNode($node->id, self::mapFieldNodes(array_values($node->children), $map), $node->columns),
                default => $node,
            },
            $schema,
        );
    }

    /** rich_status tone for a ticket priority (one of success/warning/danger/info/neutral). */
    private function priorityTone(string $priority): string
    {
        return match ($priority) {
            'urgent' => 'danger',
            'high' => 'warning',
            'normal' => 'info',
            default => 'neutral',
        };
    }

    private function priorityIcon(string $priority): string
    {
        return match ($priority) {
            'urgent', 'high' => 'flame',
            'low' => 'arrow-down',
            default => 'circle',
        };
    }

    /**
     * Build an id => display-label map from a list of data-mapper entities
     * (each exposes getId() + toArray()['name']).
     *
     * @param list<EntityInterface> $entities
     *
     * @return array<int, string>
     */
    private function idLabelMap(array $entities): array
    {
        $map = [];
        foreach ($entities as $entity) {
            /** @var array<string, mixed> $data */
            $data = $entity->toArray();
            $map[(int) ($data['id'] ?? 0)] = (string) ($data['name'] ?? '');
        }

        return $map;
    }
}
