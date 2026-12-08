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

use Middag\Demo\Helpdesk\Command\CreateTicketCommand;
use Middag\Demo\Helpdesk\Http\TicketQueueQuery;
use Middag\Demo\Helpdesk\Persistence\Model\Ticket;
use Middag\Demo\Helpdesk\Shell\Standalone\Persistence\UserRepository;
use Middag\Demo\Helpdesk\Shell\Standalone\Seed\UserSeeder;
use Middag\Demo\Helpdesk\Tests\Support\DemoTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;

/**
 * Help-desk ticket pages render as contract envelopes through the real kernel:
 * the list emits hand-built `variant`-keyed dense_table columns + metric cards;
 * the detail emits the field table + activity feed. Authenticated via DemoTestCase.
 *
 * @internal
 */
#[CoversNothing]
final class TicketContractTest extends DemoTestCase
{
    #[Test]
    public function indexRendersDenseTableWithVariantColumnsAndMetricCards(): void
    {
        $this->createTicket('Login broken', 'high');

        $blocks = $this->contentBlocks('/tickets');

        $table = $this->blockByKey($blocks, 'tickets');
        self::assertNotNull($table, 'tickets list must contain the dense_table');
        self::assertSame('dense_table', $table['type']);

        // Cells are selected by the column `variant` (not `format`) — the whole point
        // of the hand-built table; the list is the rich-cell showcase.
        $variants = array_column($table['data']['columns'], 'variant', 'key');
        self::assertSame('status', $variants['status'] ?? null);
        self::assertSame('rich_status', $variants['priority'] ?? null);
        self::assertSame('annotated', $variants['assignee'] ?? null);
        self::assertSame('tag_chips', $variants['tags'] ?? null);
        self::assertSame('timestamp', $variants['created'] ?? null);
        self::assertSame('/tickets/{id}', $table['data']['rowHref'] ?? null);

        self::assertNotNull($this->blockByKey($blocks, 'total'), 'metric_card present');
        self::assertNotEmpty($table['data']['rows'], 'seeded ticket appears as a row');
    }

    #[Test]
    public function showRendersStatusLifecycleAndTabbedDetailActivitySla(): void
    {
        $id = $this->createTicket('Cannot reset password');

        $blocks = $this->contentBlocks('/tickets/' . $id);

        // status_strip reflects the ticket's place in the status lifecycle.
        $state = $this->blockByKey($blocks, 'state');
        self::assertNotNull($state, 'ticket detail must contain the status_strip block');
        self::assertSame('status_strip', $state['type']);
        $values = array_column($state['data']['items'] ?? [], 'value', 'key');
        self::assertSame('Current', $values['new'] ?? null, 'a new ticket is at the first state');
        self::assertSame('Pending', $values['closed'] ?? null);

        // tabs groups the detail/activity/sla blocks.
        $tabs = $this->blockByKey($blocks, 'tabs');
        self::assertNotNull($tabs, 'ticket detail must contain the tabs block');
        self::assertSame('tabs', $tabs['type']);

        $nested = $this->tabsNestedBlocks($tabs);

        $detail = $this->blockByKey($nested, 'detail');
        self::assertNotNull($detail, 'Details tab carries the detail_panel');
        self::assertSame('detail_panel', $detail['type']);
        $fields = [];
        foreach ($detail['data']['sections'][0]['fields'] ?? [] as $field) {
            $fields[(string) $field['label']] = $field['value'];
        }
        self::assertSame('Cannot reset password', $fields['Subject'] ?? null);
        self::assertSame('new', $fields['Status'] ?? null);

        $activity = $this->blockByKey($nested, 'activity');
        self::assertNotNull($activity, 'Activity tab carries the activity_timeline');
        self::assertSame('activity_timeline', $activity['type']);

        $sla = $this->blockByKey($nested, 'sla');
        self::assertNotNull($sla, 'SLA tab carries the markdown_panel');
        self::assertSame('markdown_panel', $sla['type']);

        // The aside region (sidebar layout) carries the metric cards.
        $payload = $this->json($this->handle('GET', '/tickets/' . $id, [], ['HTTP_X_INERTIA' => 'true']));
        $aside = $payload['props']['contract']['layout']['regions']['aside'] ?? [];
        self::assertNotNull($this->blockByKey($aside, 'comments'), 'aside metric_card present');
        self::assertSame('sidebar', $payload['props']['contract']['layout']['template'] ?? null);
    }

    #[Test]
    public function newTicketRendersFormPanelWithEntityPickersAndConditionalAssignee(): void
    {
        $blocks = $this->contentBlocks('/tickets/new');

        $form = $this->blockByKey($blocks, 'ticket_form');
        self::assertNotNull($form, 'create page must contain the ticket form_panel');
        self::assertSame('form_panel', $form['type']);

        $components = [];
        $conditions = [];
        foreach (self::fieldNodes($form['data']['schema'] ?? []) as $field) {
            $components[$field['key'] ?? ''] = $field['component'] ?? null;
            if (isset($field['props']['requiredWhen'])) {
                $conditions[(string) $field['key']] = $field['props']['requiredWhen'];
            }
        }

        self::assertSame('entity_picker', $components['customer_id'] ?? null);
        self::assertSame('entity_picker', $components['agent_id'] ?? null);
        self::assertSame('select', $components['priority'] ?? null);
        // Assignee required_when priority is high/urgent (IN operator condition).
        self::assertSame('priority', $conditions['agent_id']['field'] ?? null);
    }

    #[Test]
    public function newTicketRendersTheWizardLayoutWithSteps(): void
    {
        $payload = $this->json($this->handle('GET', '/tickets/new', [], ['HTTP_X_INERTIA' => 'true']));
        $contract = $payload['props']['contract'];

        self::assertSame('wizard', $contract['layout']['template'] ?? null, 'create uses the wizard layout');
        $steps = $contract['layout']['meta']['steps'] ?? [];
        self::assertCount(2, $steps, 'the wizard has two steps');
        self::assertSame('active', $steps[0]['status'] ?? null, 'step 1 is active');
        self::assertSame('pending', $steps[1]['status'] ?? null, 'step 2 is pending');

        // Step 1 carries the required core and posts to the validating wizardStore.
        $form = $this->blockByKey($this->contentBlocks('/tickets/new'), 'ticket_form');
        self::assertNotNull($form);
        self::assertSame('/tickets/new', $form['data']['action'] ?? null);
        $keys = array_column(self::fieldNodes($form['data']['schema']), 'key');
        self::assertContains('subject', $keys);
        self::assertContains('customer_id', $keys);
        self::assertNotContains('sla_policy_id', $keys, 'the schedule fields belong to step 2');
    }

    #[Test]
    public function wizardAdvancesThroughStepsAndCreatesWithMergedData(): void
    {
        // Step 1: post the required core. CreateTicketRequest validates it and the
        // controller stashes the validated core in the session, then 303s to step 2.
        $step1 = $this->handle('POST', '/tickets/new', [
            'subject' => 'Wizard ticket',
            'body' => 'opened via the wizard',
            'channel' => 'web',
            'priority' => 'normal',
            'customer_id' => 1,
        ]);
        self::assertSame(303, $step1->getStatusCode());

        // Step 2 GET: step 1 now completed, step 2 active; the form posts to confirm
        // and shows only the schedule fields.
        $contract = $this->json($this->handle('GET', '/tickets/new?step=2', [], ['HTTP_X_INERTIA' => 'true']))['props']['contract'];
        $steps = $contract['layout']['meta']['steps'] ?? [];
        self::assertSame('completed', $steps[0]['status'] ?? null);
        self::assertSame('active', $steps[1]['status'] ?? null);

        $form = $this->blockByKey($contract['layout']['regions']['content'] ?? [], 'ticket_form');
        self::assertNotNull($form);
        self::assertSame('/tickets/new/confirm', $form['data']['action'] ?? null);
        $keys = array_column(self::fieldNodes($form['data']['schema']), 'key');
        self::assertContains('tags', $keys);
        self::assertNotContains('subject', $keys, 'step 2 shows only the schedule fields');

        // Step 2 submit: the optional fields merge onto the session core and create.
        $confirm = $this->handle('POST', '/tickets/new/confirm', [
            'tags' => 'wizard,demo',
            'sla_policy_id' => '',
            'due_at' => '',
        ]);
        self::assertSame(303, $confirm->getStatusCode());

        $created = Ticket::query()->where('subject', 'Wizard ticket')->get();
        self::assertCount(1, $created, 'the wizard created exactly one ticket');
        self::assertSame('wizard,demo', (string) $created[0]->tags, 'step-2 tags merged onto the step-1 core');
    }

    #[Test]
    public function storeCreatesTicketAndRedirects(): void
    {
        $response = $this->handle('POST', '/tickets', [
            'subject' => 'Printer offline',
            'body' => 'The 3rd floor printer is unreachable.',
            'priority' => 'normal',
            'channel' => 'web',
            'customer_id' => 1,
        ]);

        self::assertSame(303, $response->getStatusCode());
        $stored = Ticket::query()->where('subject', 'Printer offline')->get();
        self::assertCount(1, $stored);
        self::assertSame((int) $this->service(UserRepository::class)->findByEmail(UserSeeder::AGENT_EMAIL)?->getId(), $stored[0]->user_id, 'the opener is the signed-in user, kept for a privacy request');
        self::assertGreaterThan(0, $stored[0]->user_id);
    }

    #[Test]
    public function editPrefillsFormPanelFromStoredTicket(): void
    {
        $id = $this->createTicket('Disk full');

        $form = $this->blockByKey($this->contentBlocks('/tickets/' . $id . '/edit'), 'ticket_form');
        self::assertNotNull($form);
        self::assertSame('Disk full', $form['data']['values']['subject'] ?? null);
    }

    #[Test]
    public function entityEndpointsServeCustomerAndAgentSources(): void
    {
        // Tables are empty in the test DB (only the demo user is seeded); the
        // endpoints must still answer with a `data` array the picker can map.
        foreach (['/api/entities/customers', '/api/entities/agents'] as $url) {
            $payload = $this->json($this->handle('GET', $url));
            self::assertArrayHasKey('data', $payload);
            self::assertIsArray($payload['data']);
        }
    }

    #[Test]
    public function queueFiltersSortsAndPaginatesOnTheServer(): void
    {
        $this->createTicket('Printer jam', 'urgent');
        $this->createTicket('Password reset', 'normal');
        $this->createTicket('Projector cable', 'normal');

        $first = $this->blockByKey($this->contentBlocks('/tickets?tickets[filter][priority]=normal&tickets[sort]=subject&tickets[direction]=asc&tickets[per_page]=1'), 'tickets');
        self::assertNotNull($first);
        self::assertSame(['page' => 1, 'perPage' => 1, 'total' => 2, 'lastPage' => 2], $first['data']['pagination']);
        self::assertSame(['column' => 'subject', 'direction' => 'asc'], $first['data']['sort']);
        self::assertSame(['priority' => 'normal'], $first['data']['filters']['applied']);
        self::assertSame(['status', 'priority'], array_column($first['data']['filters']['available'], 'key'));
        self::assertSame('select', $first['data']['filters']['available'][0]['type']);
        self::assertSame(['Password reset'], array_column($first['data']['rows'], 'subject'));
        self::assertSame('contract', $first['meta']['partialReloadKey'] ?? null);

        $second = $this->blockByKey($this->contentBlocks('/tickets?tickets[filter][priority]=normal&tickets[sort]=subject&tickets[direction]=asc&tickets[per_page]=1&tickets[page]=2'), 'tickets');
        self::assertNotNull($second);
        self::assertSame(['Projector cable'], array_column($second['data']['rows'], 'subject'));

        // The metric cards still count the whole queue, not the page.
        $total = $this->blockByKey($this->contentBlocks('/tickets?tickets[filter][priority]=normal&tickets[per_page]=1'), 'total');
        self::assertSame(3, $total['data']['value'] ?? null);
    }

    #[Test]
    public function queueSearchesAndIgnoresParametersOutsideItsLists(): void
    {
        $this->createTicket('Printer jam');
        $this->createTicket('Password reset');

        $table = $this->blockByKey($this->contentBlocks('/tickets?tickets[search]=printer&tickets[sort]=password_hash&tickets[direction]=sideways&tickets[per_page]=999&tickets[page]=x&tickets[filter][status]=deleted&tickets[filter][secret]=1'), 'tickets');
        self::assertNotNull($table);
        self::assertSame(['Printer jam'], array_column($table['data']['rows'], 'subject'));
        self::assertSame(['column' => 'created', 'direction' => 'desc'], $table['data']['sort']);
        self::assertSame(['page' => 1, 'perPage' => TicketQueueQuery::MAX_PER_PAGE, 'total' => 1, 'lastPage' => 1], $table['data']['pagination']);
        self::assertSame([], $table['data']['filters']['applied']);
    }

    #[Test]
    public function queueReadsAMultiselectFilterAsAList(): void
    {
        $this->createTicket('Printer jam', 'urgent');
        $this->createTicket('Password reset', 'normal');
        $this->createTicket('Projector cable', 'low');

        $table = $this->blockByKey($this->contentBlocks('/tickets?tickets[filter][priority][]=urgent&tickets[filter][priority][]=low&tickets[filter][priority][]=bogus&tickets[sort]=subject&tickets[direction]=asc'), 'tickets');
        self::assertNotNull($table);
        self::assertSame(['Printer jam', 'Projector cable'], array_column($table['data']['rows'], 'subject'));
        // In the order of the filter's options, the unknown value dropped.
        self::assertSame(['priority' => ['low', 'urgent']], $table['data']['filters']['applied']);
    }

    #[Test]
    public function queueClampsAPagePastTheLastToTheLastPage(): void
    {
        $this->createTicket('Printer jam');
        $this->createTicket('Password reset');

        $table = $this->blockByKey($this->contentBlocks('/tickets?tickets[per_page]=1&tickets[page]=99&tickets[sort]=subject&tickets[direction]=asc'), 'tickets');
        self::assertNotNull($table);
        self::assertSame(['page' => 2, 'perPage' => 1, 'total' => 2, 'lastPage' => 2], $table['data']['pagination']);
        self::assertSame(['Printer jam'], array_column($table['data']['rows'], 'subject'));
    }

    #[Test]
    public function queueReadsNothingOutsideItsBlockKeyAndDropsMalformedValues(): void
    {
        $this->createTicket('Printer jam');
        $this->createTicket('Password reset');

        // The old top-level names are not read: the host owns them (WordPress's `page`).
        $topLevel = $this->blockByKey($this->contentBlocks('/tickets?page=2&per_page=1&search=printer&sort=subject&direction=asc'), 'tickets');
        self::assertNotNull($topLevel);
        self::assertSame(['page' => 1, 'perPage' => TicketQueueQuery::DEFAULT_PER_PAGE, 'total' => 2, 'lastPage' => 1], $topLevel['data']['pagination']);
        self::assertSame(['column' => 'created', 'direction' => 'desc'], $topLevel['data']['sort']);

        // A value of the wrong shape is dropped, never an error.
        $malformed = $this->blockByKey($this->contentBlocks('/tickets?tickets[page][]=2&tickets[per_page]=-3&tickets[search][]=x&tickets[filter]=status&tickets[sort][]=subject'), 'tickets');
        self::assertNotNull($malformed);
        self::assertSame(['page' => 1, 'perPage' => TicketQueueQuery::DEFAULT_PER_PAGE, 'total' => 2, 'lastPage' => 1], $malformed['data']['pagination']);
        self::assertSame(['column' => 'created', 'direction' => 'desc'], $malformed['data']['sort']);
        self::assertSame([], $malformed['data']['filters']['applied']);
        self::assertCount(2, $malformed['data']['rows']);
    }

    #[Test]
    public function aTagChipLinksToTheQueueSearchUnderTheBlockKey(): void
    {
        $this->service(MessageBusInterface::class)->dispatch(new CreateTicketCommand(subject: 'Printer jam', priority: 'normal', customerId: 1, tags: 'billing,printer'));

        $table = $this->blockByKey($this->contentBlocks('/tickets'), 'tickets');
        $hrefs = array_merge(...array_map(static fn (array $row): array => array_column($row['tags'] ?? [], 'href'), $table['data']['rows'] ?? []));
        self::assertNotSame([], $hrefs, 'a seeded ticket carries tag chips');
        foreach ($hrefs as $href) {
            self::assertMatchesRegularExpression('#^/tickets\?tickets%5Bsearch%5D=[^&]+$#', $href);
        }
    }

    #[Test]
    public function queuePartialReloadOfTheContractReturnsTheNewPage(): void
    {
        $this->createTicket('Printer jam');
        $this->createTicket('Password reset');

        $payload = $this->json($this->handle('GET', '/tickets?tickets[per_page]=1&tickets[page]=2&tickets[sort]=subject&tickets[direction]=asc', [], [
            'HTTP_X_INERTIA' => 'true',
            'HTTP_X_INERTIA_PARTIAL_COMPONENT' => 'Page',
            'HTTP_X_INERTIA_PARTIAL_DATA' => 'contract',
        ]));

        $content = $payload['props']['contract']['layout']['regions']['content'] ?? [];
        $table = $this->blockByKey($content, 'tickets');
        self::assertNotNull($table, 'the partial reload of `contract` carries the table');
        self::assertSame(['Printer jam'], array_column($table['data']['rows'], 'subject'));
    }

    private function createTicket(string $subject, string $priority = 'normal'): int
    {
        $envelope = $this->service(MessageBusInterface::class)
            ->dispatch(new CreateTicketCommand(subject: $subject, priority: $priority, customerId: 1));

        return (int) $envelope->last(HandledStamp::class)?->getResult();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function contentBlocks(string $path): array
    {
        $payload = $this->json($this->handle('GET', $path, [], ['HTTP_X_INERTIA' => 'true']));
        self::assertSame('Page', $payload['component']);

        // The list page uses dashboard (metric cards in `metrics`, table in
        // `content`); create/edit use stack (`content`); the sidebar detail page
        // uses `main`. Merge all three so callers find their blocks by key.
        $regions = $payload['props']['contract']['layout']['regions'] ?? [];

        return array_merge($regions['metrics'] ?? [], $regions['content'] ?? [], $regions['main'] ?? []);
    }

    /**
     * @param list<array<string, mixed>> $blocks
     *
     * @return null|array<string, mixed>
     */
    private function blockByKey(array $blocks, string $key): ?array
    {
        foreach ($blocks as $block) {
            if (($block['key'] ?? '') === $key) {
                return $block;
            }
        }

        return null;
    }

    /**
     * Flatten the child blocks nested inside a `tabs` block's tabs[].blocks[].
     *
     * @param null|array<string, mixed> $tabsBlock
     *
     * @return list<array<string, mixed>>
     */
    private function tabsNestedBlocks(?array $tabsBlock): array
    {
        $out = [];
        foreach ($tabsBlock['data']['tabs'] ?? [] as $tab) {
            foreach ($tab['blocks'] ?? [] as $block) {
                $out[] = $block;
            }
        }

        return $out;
    }
}
