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

namespace Middag\Demo\Helpdesk\Tests\Shells\WordPress;

use HelpdeskFixture\FixtureController;
use HelpdeskFixture\FixtureHookFacade;
use HelpdeskFixture\Kernel as FixtureKernel;
use Middag\Demo\Helpdesk\Http\TicketController;
use Middag\Demo\Helpdesk\Shell\WordPress\Facade\HelpdeskHookFacade;
use Middag\Demo\Helpdesk\Shell\WordPress\Kernel;
use Middag\Framework\Http\Security\AccessOutcome;
use Middag\Framework\Kernel\Contract\HookManagerInterface;
use Middag\WordPress\Http\WpSurface;
use Middag\WordPress\Security\WpCallbackGate;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use wpdb;

/**
 * The help desk and a second framework-based plugin on one WordPress site
 * (DEMO-002, point 8): the fixture plugin of
 * tests/Shells/WordPress/fixtures/helpdesk-fixture, which the site of the
 * WordPress E2E jobs activates beside the help desk on the help desk's
 * libraries. In the one process that loads the site, each plugin booted its
 * own kernel, container and facade slot, and each callback decides through
 * its own gate and capability map: a user who holds only one plugin's
 * capability is granted there and refused by the other, a user who holds
 * both is granted by both. Over real HTTP (WORDPRESS_URL), each plugin serves
 * its own admin page to its own capability, a POST without the token is
 * refused by either plugin before its controller, the nonce of one plugin's
 * page action never validates in the other, and each plugin's own nonce
 * passes.
 *
 * @internal
 */
#[CoversNothing]
final class TwoPluginsOneSiteTest extends TestCase
{
    private const string FIXTURE_PING = '/wp-admin/admin.php?page=' . FixtureKernel::COMPONENT . '&route=%2Fping';

    private const string HELPDESK_CUSTOMERS = '/wp-admin/admin.php?page=' . Kernel::COMPONENT . '&route=%2Fapi%2Fentities%2Fcustomers';

    private const string HELPDESK_TICKETS = '/wp-admin/admin.php?page=' . Kernel::COMPONENT . '&route=%2Fapi%2Ftickets';

    private const array JSON = ['Accept: application/json'];

    /** @var list<int> the users this test created */
    private array $users = [];

    private int $previousUser = 0;

    protected function setUp(): void
    {
        $this->previousUser = get_current_user_id();
    }

    protected function tearDown(): void
    {
        wp_set_current_user($this->previousUser);

        require_once ABSPATH . 'wp-admin/includes/user.php';

        foreach ($this->users as $user) {
            wp_delete_user($user);
        }
    }

    #[Test]
    public function eachPluginBootedItsOwnKernelAndFacadeSlot(): void
    {
        self::assertNotSame(Kernel::container(), FixtureKernel::container());

        $helpdeskHooks = HelpdeskHookFacade::getFacadeRoot();
        $fixtureHooks = FixtureHookFacade::getFacadeRoot();
        self::assertInstanceOf(HookManagerInterface::class, $helpdeskHooks);
        self::assertInstanceOf(HookManagerInterface::class, $fixtureHooks);
        self::assertNotSame($helpdeskHooks, $fixtureHooks);
        self::assertSame(Kernel::get(HookManagerInterface::class), $helpdeskHooks);
        self::assertSame(FixtureKernel::get(HookManagerInterface::class), $fixtureHooks);
    }

    #[Test]
    public function eachCallbackDecidesThroughItsOwnGateAndCapabilityMap(): void
    {
        wp_set_current_user($this->userWith('helpdesk_fixture_view'));
        self::assertSame(AccessOutcome::Granted, $this->fixtureDecides());
        self::assertSame(AccessOutcome::CapabilityDenied, $this->helpdeskDecides());

        wp_set_current_user($this->userWith('middag_helpdesk_access'));
        self::assertSame(AccessOutcome::CapabilityDenied, $this->fixtureDecides());
        self::assertSame(AccessOutcome::Granted, $this->helpdeskDecides());

        wp_set_current_user($this->userWith('helpdesk_fixture_view', 'middag_helpdesk_access'));
        self::assertSame(AccessOutcome::Granted, $this->fixtureDecides());
        self::assertSame(AccessOutcome::Granted, $this->helpdeskDecides());
    }

    #[Test]
    public function eachPluginServesItsPageToItsOwnCapabilityOnly(): void
    {
        $fixtureOnly = $this->signedIn($this->userWith('helpdesk_fixture_view'));
        $fixture = $fixtureOnly->request('GET', self::FIXTURE_PING, [], self::JSON);
        self::assertSame(200, $fixture['status'], $fixture['body']);
        self::assertSame(FixtureKernel::COMPONENT, SiteBrowser::json($fixture)['component'] ?? null);
        self::assertSame(403, $fixtureOnly->request('GET', self::HELPDESK_CUSTOMERS, [], self::JSON)['status'], 'the help desk refuses a user without its capability');

        $helpdeskOnly = $this->signedIn($this->userWith('middag_helpdesk_access'));
        $helpdesk = $helpdeskOnly->request('GET', self::HELPDESK_CUSTOMERS, [], self::JSON);
        self::assertSame(200, $helpdesk['status'], $helpdesk['body']);
        self::assertNotSame([], SiteBrowser::json($helpdesk), 'the help desk answers with its customers');
        self::assertSame(403, $helpdeskOnly->request('GET', self::FIXTURE_PING, [], self::JSON)['status'], 'the fixture refuses a user without its capability');

        $both = $this->signedIn($this->userWith('helpdesk_fixture_view', 'middag_helpdesk_access'));
        self::assertSame(200, $both->request('GET', self::FIXTURE_PING, [], self::JSON)['status']);
        self::assertSame(200, $both->request('GET', self::HELPDESK_CUSTOMERS, [], self::JSON)['status']);
    }

    #[Test]
    public function eachPluginChecksItsOwnNonceBeforeItsController(): void
    {
        $browser = $this->signedIn($this->userWith('helpdesk_fixture_view', 'middag_helpdesk_access'));
        $tickets = $this->ticketCount();

        $fixture = $browser->request('POST', self::FIXTURE_PING, [], self::JSON);
        self::assertSame(403, $fixture['status'], $fixture['body']);
        self::assertSame('csrf_token_mismatch', SiteBrowser::json($fixture)['error'] ?? null);

        $helpdesk = $browser->request('POST', self::HELPDESK_TICKETS, $this->ticket(), self::JSON);
        self::assertSame(403, $helpdesk['status'], $helpdesk['body']);
        self::assertSame('csrf_token_mismatch', SiteBrowser::json($helpdesk)['error'] ?? null);
        self::assertSame($tickets, $this->ticketCount(), 'the refused POST created no ticket');

        // The nonce of the fixture's page action, from its own page.
        $fixtureNonce = SiteBrowser::json($browser->request('GET', self::FIXTURE_PING, [], self::JSON))['token'] ?? null;
        self::assertIsString($fixtureNonce);
        $helpdeskNonce = $browser->pageNonce();
        self::assertNotSame($fixtureNonce, $helpdeskNonce);

        $crossed = $browser->request('POST', self::HELPDESK_TICKETS, $this->ticket(), [...self::JSON, 'X-CSRF-Token: ' . $fixtureNonce]);
        self::assertSame(403, $crossed['status'], 'the fixture nonce does not validate in the help desk');
        self::assertSame('csrf_token_mismatch', SiteBrowser::json($crossed)['error'] ?? null);

        $crossed = $browser->request('POST', self::FIXTURE_PING, [], [...self::JSON, 'X-CSRF-Token: ' . $helpdeskNonce]);
        self::assertSame(403, $crossed['status'], 'the help desk nonce does not validate in the fixture');
        self::assertSame('csrf_token_mismatch', SiteBrowser::json($crossed)['error'] ?? null);

        $fixture = $browser->request('POST', self::FIXTURE_PING, [], [...self::JSON, 'X-CSRF-Token: ' . $fixtureNonce]);
        self::assertSame(200, $fixture['status'], $fixture['body']);
        self::assertSame(['component' => FixtureKernel::COMPONENT, 'method' => 'POST'], array_intersect_key(SiteBrowser::json($fixture), ['component' => true, 'method' => true]));

        $helpdesk = $browser->request('POST', self::HELPDESK_TICKETS, $this->ticket(), [...self::JSON, 'X-CSRF-Token: ' . $helpdeskNonce]);
        self::assertSame(201, $helpdesk['status'], $helpdesk['body']);
        self::assertSame($tickets + 1, $this->ticketCount());
    }

    private function fixtureDecides(): AccessOutcome
    {
        $gate = FixtureKernel::get(WpCallbackGate::class);
        self::assertInstanceOf(WpCallbackGate::class, $gate);

        return $gate->decide(FixtureController::class, 'ping', WpSurface::Admin, ['GET'], false);
    }

    private function helpdeskDecides(): AccessOutcome
    {
        $gate = Kernel::get(WpCallbackGate::class);
        self::assertInstanceOf(WpCallbackGate::class, $gate);

        return $gate->decide(TicketController::class, 'index', WpSurface::Admin, ['GET'], false);
    }

    /**
     * A subscriber of the site who also holds the given capabilities, with
     * the E2E password, so a browser can sign in as them.
     */
    private function userWith(string ...$capabilities): int
    {
        $login = 'two-plugins-' . bin2hex(random_bytes(4));
        $id = wp_insert_user(['user_login' => $login, 'user_email' => $login . '@example.com', 'user_pass' => (string) getenv('DEMO_USER_PASSWORD'), 'role' => 'subscriber']);
        self::assertIsInt($id);
        $this->users[] = $id;

        $user = get_user_by('id', $id);
        self::assertNotFalse($user);

        foreach ($capabilities as $capability) {
            $user->add_cap($capability);
        }

        return $id;
    }

    private function signedIn(int $user): SiteBrowser
    {
        $browser = SiteBrowser::open();

        if (!$browser instanceof SiteBrowser) {
            self::markTestSkipped('Serve the site at WORDPRESS_URL and set DEMO_USER_PASSWORD.');
        }

        $account = get_user_by('id', $user);
        self::assertNotFalse($account);
        $browser->signIn($account->user_email);

        return $browser;
    }

    private function ticketCount(): int
    {
        $wpdb = $GLOBALS['wpdb'] ?? null;
        self::assertInstanceOf(wpdb::class, $wpdb);

        return (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}" . Kernel::TABLE_PREFIX . 'tickets');
    }

    /**
     * @return array<string, string>
     */
    private function ticket(): array
    {
        return ['subject' => 'Two plugins ' . bin2hex(random_bytes(4)), 'customer_id' => '1', 'priority' => 'normal', 'channel' => 'web'];
    }
}
