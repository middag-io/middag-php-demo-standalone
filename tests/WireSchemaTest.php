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

use Middag\Demo\Helpdesk\Persistence\Repository\HelpdeskRepositories;
use Middag\Demo\Helpdesk\Seed\HelpdeskSeeder;
use Middag\Demo\Helpdesk\Shell\Standalone\Seed\UserSeeder;
use Middag\Demo\Helpdesk\Tests\Support\DemoTestCase;
use Middag\Framework\Database\Contract\ConnectionAdapterInterface;
use Middag\Framework\Filesystem\Contract\FilesystemInterface;
use Middag\Framework\Http\Contract\AuthenticatorInterface;
use Middag\Ui\Block\BlockDescriptor;
use Middag\Ui\Region\PollConfig;
use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Errors\ValidationError;
use Opis\JsonSchema\Resolvers\SchemaResolver;
use Opis\JsonSchema\Validator;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Validates what the demo emits against the JSON Schema that middag-io/ui publishes
 * with the package (schema/page-contract.json and schema/fragment.json).
 *
 * The page contract of every route must match the schema root. The form nodes a
 * form_panel carries as free `data` are checked against their own definitions:
 * each schema node against FormSchemaNode (which covers FormFieldNode, the field
 * props, FormFieldValidation, FormCondition and the FormComponent enum). Several
 * of those ui types are schema-only, so this is the proof that the emitted forms
 * keep their shape.
 *
 * @internal
 */
#[CoversNothing]
final class WireSchemaTest extends DemoTestCase
{
    private const string SCHEMA_ID = 'https://ui-docs.middag.io/schemas/ui/2/page-contract.json';

    private const string FRAGMENT_SCHEMA_ID = 'https://ui-docs.middag.io/schemas/ui/2/fragment.json';

    private const string PAGE_PROPS_SCHEMA_ID = 'https://ui-docs.middag.io/schemas/ui/2/page-props.json';

    /**
     * The `*BlockData` definitions the demo routes reach, sorted.
     */
    private const array BLOCK_DATA_DEFINITIONS = [
        'ActionGridBlockData',
        'ActivityTimelineBlockData',
        'CardGridBlockData',
        'ChartBlockData',
        'DenseTableBlockData',
        'DetailPanelBlockData',
        'EmptyStateBlockData',
        'FormPanelBlockData',
        'LinkListBlockData',
        'MarkdownPanelBlockData',
        'MetricCardBlockData',
        'StatusStripBlockData',
        'TabsBlockData',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        HelpdeskSeeder::seed(HelpdeskRepositories::on($this->service(ConnectionAdapterInterface::class)));
        // /coverage needs helpdesk:supervise.
        $this->signIn(UserSeeder::SUPERVISOR_EMAIL);
    }

    #[Test]
    #[DataProvider('routes')]
    public function pageContractMatchesThePublishedSchema(string $route): void
    {
        $contract = $this->contractOf($route);

        $this->assertValid($contract, self::SCHEMA_ID, $route);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function routes(): iterable
    {
        foreach (['/', '/tickets', '/tickets/1', '/tickets/1/edit', '/tickets/1/attachments', '/tickets/new', '/tickets/new?step=1', '/agents', '/agents/1', '/customers', '/parity', '/help', '/coverage', '/ui/page'] as $route) {
            yield $route => [$route];
        }
    }

    /**
     * The props of every page response (the contract plus overlay, help,
     * inspector and editablePanel, next to the shared props the host merges)
     * match the published page props schema.
     */
    #[Test]
    #[DataProvider('inertiaRoutes')]
    public function pagePropsMatchThePublishedSchema(string $route): void
    {
        $this->service(AuthenticatorInterface::class)->login(1, ['name' => 'Supervisor', 'capabilities' => ['helpdesk:access', 'helpdesk:supervise']]);

        $props = $this->json($this->handle('GET', $route, [], ['HTTP_X_INERTIA' => 'true']))['props'];

        $this->assertValid($props, self::PAGE_PROPS_SCHEMA_ID, $route . ' props');
    }

    /**
     * The routes that answer with an Inertia page; /ui/page serves the bare
     * contract.
     *
     * @return iterable<string, array{string}>
     */
    public static function inertiaRoutes(): iterable
    {
        foreach (self::routes() as $name => $route) {
            if ($name !== '/ui/page') {
                yield $name => $route;
            }
        }
    }

    /**
     * The `data` of every block a route emits matches the schema-only
     * `*BlockData` definition of its type, when middag-io/ui publishes one.
     * The block types the demo emits must all be checked: a type in the
     * expected list without a definition, or a definition the routes never
     * reach, fails the test.
     */
    #[Test]
    public function blockDataMatchesItsBlockDataDefinition(): void
    {
        $checked = [];
        foreach (self::routes() as [$route]) {
            foreach ($this->blocksOf($this->contractOf($route)) as $block) {
                $type = (string) ($block['type'] ?? '');
                $definition = $this->blockDataDefinition($type);
                if ($definition === null) {
                    continue;
                }
                $this->assertValid($block['data'] ?? null, self::SCHEMA_ID . '#/$defs/' . $definition, $route . ' ' . $type . ' block ' . ($block['key'] ?? '?'));
                $checked[$definition] = true;
            }
        }

        $checked = array_keys($checked);
        sort($checked);

        self::assertSame(self::BLOCK_DATA_DEFINITIONS, $checked);
    }

    /**
     * The structured cells of the ticket queue match the schema-only cell
     * shapes of their column variant: a `rich_status` cell is a
     * RichStatusValue and an `annotated` cell an AnnotatedValue.
     */
    #[Test]
    public function denseTableCellsMatchTheirCellValueDefinitions(): void
    {
        $definitions = ['rich_status' => 'RichStatusValue', 'annotated' => 'AnnotatedValue'];
        $checked = [];
        foreach ($this->blocksOf($this->contractOf('/tickets')) as $block) {
            if (($block['type'] ?? null) !== 'dense_table') {
                continue;
            }
            foreach ((array) ($block['data']['columns'] ?? []) as $column) {
                $definition = $definitions[$column['variant'] ?? ''] ?? null;
                if ($definition === null) {
                    continue;
                }
                foreach ((array) ($block['data']['rows'] ?? []) as $row) {
                    $this->assertValid($row[$column['key']] ?? null, self::SCHEMA_ID . '#/$defs/' . $definition, '/tickets ' . $column['key'] . ' cell');
                    $checked[$definition] = true;
                }
            }
        }

        $checked = array_keys($checked);
        sort($checked);

        self::assertSame(['AnnotatedValue', 'RichStatusValue'], $checked);
    }

    #[Test]
    public function loginPageContractMatchesThePublishedSchema(): void
    {
        $this->logout();

        $this->assertValid($this->contractOf('/login'), self::SCHEMA_ID, '/login');
    }

    #[Test]
    public function fragmentMatchesThePublishedFragmentSchema(): void
    {
        $fragment = $this->json($this->handle('GET', '/ui/fragment'));

        $this->assertValid($fragment, self::FRAGMENT_SCHEMA_ID, '/ui/fragment');
    }

    #[Test]
    public function formPanelNodesMatchFormSchemaNode(): void
    {
        $nodes = [];
        foreach (['/tickets/1/edit', '/tickets/new?step=1'] as $route) {
            foreach ($this->formPanels($this->contractOf($route)) as $panel) {
                foreach ((array) ($panel['data']['schema'] ?? []) as $node) {
                    $nodes[] = $node;
                }
            }
        }

        self::assertNotEmpty($nodes, 'the ticket forms emit schema nodes');
        foreach ($nodes as $node) {
            $this->assertValid($node, self::SCHEMA_ID . '#/$defs/FormSchemaNode', 'form node ' . ($node['key'] ?? '?'));
        }

        $kinds = array_column($nodes, 'kind');
        self::assertContains('section', $kinds, 'the ticket form is laid out in sections');
        $fields = self::fieldNodes($nodes);
        $components = array_column($fields, 'component');
        self::assertContains('select', $components, 'option fields (OptionFieldProps) are covered');
        self::assertContains('entity_picker', $components);
        self::assertNotEmpty(array_filter($fields, static fn (array $node): bool => isset($node['props']['validation'])), 'FormFieldValidation is covered');
        self::assertNotEmpty(array_filter($fields, static fn (array $node): bool => isset($node['props']['requiredWhen']) || isset($node['props']['visibleWhen'])), 'FormCondition is covered');
    }

    #[Test]
    public function closeActionResultMatchesActionResult(): void
    {
        $result = $this->json($this->handle('POST', '/tickets/1/close', [], ['HTTP_ACCEPT' => 'application/json']));

        $this->assertValid($result, self::SCHEMA_ID . '#/$defs/ActionResult', 'close action result');
    }

    #[Test]
    public function pollConfigMatchesTheSchema(): void
    {
        // Emission only: RegionBuilder cannot attach a poll config to a block.
        $block = new BlockDescriptor('dense_table', 'queue', ['columns' => [], 'rows' => []], poll: new PollConfig('/tickets', 15000));
        $this->assertValid($block->jsonSerialize(), self::SCHEMA_ID . '#/$defs/BlockDescriptor', 'polled block');
        self::assertSame(15000, $block->jsonSerialize()['poll']['intervalMs'] ?? null);
    }

    #[Test]
    public function agentEditablePanelMatchesTheSchema(): void
    {
        $this->service(AuthenticatorInterface::class)->login(1, ['name' => 'Supervisor', 'capabilities' => ['helpdesk:access', 'helpdesk:supervise']]);

        // The page config the agents page ships next to its contract.
        $props = $this->json($this->handle('GET', '/agents', [], ['HTTP_X_INERTIA' => 'true']))['props'];
        $this->assertValid($props['editablePanel'] ?? null, self::SCHEMA_ID . '#/$defs/EditablePanelDescriptor', 'agents editable panel');

        // The form the panel endpoint serves: FormSectionNode, FormGroupNode and
        // FormFieldNode, each valid as a FormSchemaNode.
        $descriptor = $this->json($this->handle('GET', '/agents/1/panel', [], ['HTTP_ACCEPT' => 'application/json']));
        self::assertNotEmpty($descriptor['schema'] ?? []);
        foreach ($descriptor['schema'] as $node) {
            $this->assertValid($node, self::SCHEMA_ID . '#/$defs/FormSchemaNode', 'panel node ' . ($node['id'] ?? '?'));
        }
    }

    #[Test]
    public function attachmentFileValueMatchesTheSchema(): void
    {
        $tmp = (string) tempnam(sys_get_temp_dir(), 'att');
        file_put_contents($tmp, 'wire');
        $upload = $this->handle('POST', '/tickets/1/attachments/upload', [], [], ['file' => new UploadedFile($tmp, 'wire.txt', null, null, true)]);
        $location = (string) $upload->headers->get('Location');
        self::assertStringContainsString('?token=', $location);

        // The pending upload comes back as the file field's FileValue, with its token.
        $contract = $this->contractOf($location);
        $this->assertValid($contract, self::SCHEMA_ID, 'attachments with a pending upload');
        $value = $this->formPanels($contract)[0]['data']['values']['file'] ?? null;
        self::assertIsArray($value);
        self::assertArrayHasKey('uploadToken', $value);
        $this->assertValid($value, self::SCHEMA_ID . '#/$defs/FileValue', 'pending upload file value');

        $path = 'attachments/' . $value['uploadToken'] . '.bin';
        $files = $this->service(FilesystemInterface::class);
        if ($files->exists($path)) {
            $files->delete($path);
        }
    }

    #[Test]
    public function flashedFieldErrorsMatchTheSharedPropsSchema(): void
    {
        $this->handle('POST', '/tickets', ['priority' => 'high'], ['HTTP_REFERER' => 'http://localhost/tickets/new']);
        $errors = $this->sharedErrorsOf('/tickets/new');

        $this->assertValid($errors, self::SCHEMA_ID . '#/$defs/SharedProps/properties/errors', 'flashed errors');
        $this->assertValid($errors, self::SCHEMA_ID . '#/$defs/FormErrors', 'flashed errors');
        self::assertIsArray($errors['subject'] ?? null, 'the missing subject is flashed as a structured message');
        foreach (array_is_list($errors['subject']) ? $errors['subject'] : [$errors['subject']] as $message) {
            $this->assertValid($message, self::SCHEMA_ID . '#/$defs/FieldMessage', 'flashed subject error');
        }
    }

    #[Test]
    public function flashedErrorsInANamedBagMatchTheFormErrorBagsSchema(): void
    {
        $this->handle('POST', '/tickets', ['priority' => 'high'], ['HTTP_REFERER' => 'http://localhost/tickets/new', 'HTTP_X_INERTIA_ERROR_BAG' => 'ticket']);
        $errors = $this->sharedErrorsOf('/tickets/new');

        self::assertSame(['ticket'], array_keys($errors), 'the field map is nested under the bag the request named');
        $this->assertValid($errors, self::SCHEMA_ID . '#/$defs/FormErrorBags', 'bagged errors');
        $this->assertValid($errors, self::SCHEMA_ID . '#/$defs/SharedProps/properties/errors', 'bagged errors');
        self::assertArrayHasKey('subject', $errors['ticket']);
    }

    /**
     * @return array<string, mixed>
     */
    private function contractOf(string $route): array
    {
        $payload = $this->json($this->handle('GET', $route, [], ['HTTP_X_INERTIA' => 'true']));
        $contract = $payload['props']['contract'] ?? $payload;

        self::assertIsArray($contract, $route . ' emits a contract');

        return $contract;
    }

    /**
     * @param array<string, mixed> $contract
     *
     * @return list<array<string, mixed>>
     */
    private function formPanels(array $contract): array
    {
        return array_values(array_filter(
            $this->blocksOf($contract),
            static fn (array $block): bool => ($block['type'] ?? null) === 'form_panel',
        ));
    }

    /**
     * Every block of the contract, including the blocks nested in tabs.
     *
     * @param array<string, mixed> $contract
     *
     * @return list<array<string, mixed>>
     */
    private function blocksOf(array $contract): array
    {
        $found = [];
        $walk = static function (array $blocks) use (&$walk, &$found): void {
            foreach ($blocks as $block) {
                $found[] = (array) $block;
                foreach ((array) ($block['data']['tabs'] ?? []) as $tab) {
                    $walk((array) ($tab['blocks'] ?? []));
                }
            }
        };
        foreach ((array) ($contract['layout']['regions'] ?? []) as $blocks) {
            $walk((array) $blocks);
        }

        return $found;
    }

    /**
     * The schema definition that types the `data` of a block type, such as
     * CardGridBlockData for `card_grid`, or null when the schema has none.
     */
    private function blockDataDefinition(string $type): ?string
    {
        $definition = str_replace('_', '', ucwords($type, '_')) . 'BlockData';
        $schema = json_decode((string) file_get_contents($this->projectRoot() . '/vendor/middag-io/ui/schema/page-contract.json'), true);
        \assert(\is_array($schema));

        return isset($schema['$defs'][$definition]) ? $definition : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function sharedErrorsOf(string $route): array
    {
        $errors = $this->json($this->handle('GET', $route, [], ['HTTP_X_INERTIA' => 'true']))['props']['errors'] ?? null;
        self::assertIsArray($errors);

        return $errors;
    }

    private function assertValid(mixed $data, string $schemaRef, string $label): void
    {
        $result = $this->validator()->validate(json_decode((string) json_encode($data)), $schemaRef);

        self::assertTrue(
            $result->isValid(),
            $label . ' does not match ' . $schemaRef . ': ' . json_encode($result->error() instanceof ValidationError ? (new ErrorFormatter())->format($result->error()) : [], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
        );
    }

    private function validator(): Validator
    {
        $validator = new Validator();
        $validator->setMaxErrors(5);

        $resolver = $validator->resolver();
        \assert($resolver instanceof SchemaResolver);
        $schemaDir = $this->projectRoot() . '/vendor/middag-io/ui/schema';
        $resolver->registerFile(self::SCHEMA_ID, $schemaDir . '/page-contract.json');
        $resolver->registerFile(self::FRAGMENT_SCHEMA_ID, $schemaDir . '/fragment.json');
        $resolver->registerFile(self::PAGE_PROPS_SCHEMA_ID, $schemaDir . '/page-props.json');

        return $validator;
    }

    private function logout(): void
    {
        $this->handle('POST', '/logout');
    }
}
