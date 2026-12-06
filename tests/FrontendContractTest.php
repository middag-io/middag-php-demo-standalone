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
use Middag\Demo\Helpdesk\Tests\Support\DemoTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;

/**
 * Proves the contract-driven cycle a `@middag-io/react` client consumes:
 * every page is a middag-io/ui PageContract delivered over Inertia in a reserved
 * `props.contract`, plus SharedProps on every response, mounting on `#middag-app`.
 *
 * The landing page `/` is the help-desk dashboard (basic shell); the ticket
 * create/detail flow exercises the form pipeline + PRG flash/error SharedProps.
 *
 * @internal
 */
#[CoversNothing]
final class FrontendContractTest extends DemoTestCase
{
    #[Test]
    public function indexEmitsPageContractViaInertia(): void
    {
        $response = $this->handle('GET', '/', [], ['HTTP_X_INERTIA' => 'true']);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('true', $response->headers->get('X-Inertia'));

        $payload = $this->json($response);
        self::assertSame('Page', $payload['component']);

        $contract = $payload['props']['contract'] ?? null;
        self::assertIsArray($contract, 'page must be delivered as a ui contract in props.contract');
        self::assertSame('2', $contract['version']);
        self::assertSame('basic', $contract['shell']);
        self::assertSame('dashboard', $contract['layout']['template']);
        self::assertArrayHasKey('content', $contract['layout']['regions']);
    }

    #[Test]
    public function everyInertiaResponseCarriesSharedProps(): void
    {
        $payload = $this->json($this->handle('GET', '/', [], ['HTTP_X_INERTIA' => 'true']));

        foreach (['auth', 'flash', 'errors', 'navigation', 'theme', 'locale'] as $key) {
            self::assertArrayHasKey($key, $payload['props'], sprintf("SharedProp '%s' must be present", $key));
        }

        self::assertArrayNotHasKey('version', $payload['props'], "the asset version rides Inertia's own envelope key, not a shared prop");
        self::assertSame('light', $payload['props']['theme']['appearance']);
    }

    #[Test]
    public function firstVisitShellMountsOnMiddagApp(): void
    {
        $html = (string) $this->handle('GET', '/')->getContent();

        self::assertStringContainsString('id="middag-app"', $html);
        self::assertStringContainsString('data-page', $html);
    }

    #[Test]
    public function createPageEmitsFormPanelBlock(): void
    {
        $payload = $this->json($this->handle('GET', '/tickets/new', [], ['HTTP_X_INERTIA' => 'true']));

        $blocks = $payload['props']['contract']['layout']['regions']['content'] ?? [];
        $types = array_column($blocks, 'type');

        self::assertContains('form_panel', $types);
    }

    #[Test]
    public function showEmitsDetailContract(): void
    {
        $id = $this->createTicket('Detail me');

        $payload = $this->json($this->handle('GET', '/tickets/' . $id, [], ['HTTP_X_INERTIA' => 'true']));

        self::assertSame('Page', $payload['component']);
        self::assertSame('2', $payload['props']['contract']['version']);
    }

    #[Test]
    public function createFlashesSuccessOnNextVisit(): void
    {
        // PRG: the web create flashes via the framework FlashBag; the next
        // Inertia visit surfaces it as the `flash` SharedProp (ShareFlashMiddleware).
        $this->handle('POST', '/tickets', [
            'subject' => 'Flashed',
            'priority' => 'normal',
            'channel' => 'web',
            'customer_id' => 1,
        ]);

        $payload = $this->json($this->handle('GET', '/', [], ['HTTP_X_INERTIA' => 'true']));

        self::assertSame(['Ticket created.'], $payload['props']['flash']['success'] ?? null, 'flash is a list per level');
    }

    #[Test]
    public function invalidCreateRedirectsBackWithFlashedErrors(): void
    {
        // Web half: missing required `subject` -> MiddagValidationException; the
        // kernel flashes the field errors and redirects back (303). The next visit
        // surfaces them as the `errors` SharedProp for useForm().errors.
        $response = $this->handle('POST', '/tickets', ['priority' => 'high'], ['HTTP_REFERER' => 'http://localhost/tickets/new']);

        self::assertSame(303, $response->getStatusCode());
        self::assertStringContainsString('/tickets/new', (string) $response->headers->get('Location'));

        $payload = $this->json($this->handle('GET', '/tickets/new', [], ['HTTP_X_INERTIA' => 'true']));
        self::assertArrayHasKey('subject', $payload['props']['errors'] ?? []);
    }

    private function createTicket(string $subject): int
    {
        $envelope = $this->service(MessageBusInterface::class)
            ->dispatch(new CreateTicketCommand(subject: $subject, customerId: 1));

        return (int) $envelope->last(HandledStamp::class)?->getResult();
    }
}
