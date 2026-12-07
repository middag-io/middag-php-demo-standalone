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

namespace Middag\Demo\Helpdesk\Tests\Shells\Moodle;

use advanced_testcase;
use context_system;
use local_helpdeskfixture\app\FixtureController;
use local_helpdeskfixture\app\FixtureHookFacade;
use local_helpdeskfixture\app\Kernel as FixtureKernel;
use local_helpdeskfixture\app\ViewCapability;
use Middag\Demo\Helpdesk\Http\TicketController;
use Middag\Demo\Helpdesk\Security\AccessCapability;
use Middag\Demo\Helpdesk\Shell\Moodle\Facade\HelpdeskHookFacade;
use Middag\Demo\Helpdesk\Shell\Moodle\Kernel;
use Middag\Demo\Helpdesk\Tests\Shells\Moodle\Support\HelpdeskTestContainer;
use Middag\Framework\Http\Auth\CapabilityRequirement;
use Middag\Framework\Http\Contract\CapabilityCheckerInterface;
use Middag\Framework\Http\Security\AccessOutcome;
use Middag\Framework\Kernel\Contract\HookManagerInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use stdClass;
use Symfony\Component\HttpFoundation\Request;

/**
 * The help desk and a second framework-based plugin on one Moodle site
 * (DEMO-002, "Moodle host callbacks"): in one request each serves its page and
 * answers its callback with its own kernel, facade slot, gate and capability
 * map. A user who holds only one plugin's capability is granted there and
 * refused by the other, and a key of one map means nothing to the other.
 *
 * The fixture plugin lives in tests/Shells/Moodle/fixtures/local_helpdeskfixture
 * and is installed beside the help desk by the Moodle PHPUnit job. Runs in
 * Moodle's PHPUnit against the installed plugins, never in the root suite.
 *
 * @internal
 */
#[CoversNothing]
final class TwoPluginsOneSiteTest extends advanced_testcase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->resetAfterTest();
        Kernel::resetAll();

        require_once $GLOBALS['CFG']->dirroot . '/local/helpdeskfixture/lib.php';
    }

    protected function tearDown(): void
    {
        Kernel::resetAll();
        parent::tearDown();
    }

    public function testEachPluginBootsItsOwnKernelAndFacadeSlot(): void
    {
        Kernel::init();
        FixtureKernel::init();

        self::assertNotSame(Kernel::container(), FixtureKernel::container());
        self::assertSame(Kernel::container()->get(HookManagerInterface::class), HelpdeskHookFacade::getFacadeRoot());
        self::assertSame(FixtureKernel::container()->get(HookManagerInterface::class), FixtureHookFacade::getFacadeRoot());
        self::assertNotSame(HelpdeskHookFacade::getFacadeRoot(), FixtureHookFacade::getFacadeRoot());
    }

    public function testEachPluginServesItsPageThroughItsOwnGateInOneRequest(): void
    {
        $this->setUser($this->userWith('local/helpdeskfixture:view'));

        $fixture = FixtureKernel::handleRequest(Request::create('/ping'));
        $helpdesk = Kernel::handleRequest(Request::create('/tickets'));

        self::assertSame(200, $fixture->getStatusCode(), (string) $fixture->getContent());
        self::assertSame(['component' => FixtureKernel::COMPONENT], json_decode((string) $fixture->getContent(), true));
        self::assertSame(403, $helpdesk->getStatusCode(), 'the help desk gate refuses a user without its capability');

        $this->setUser($this->userWith('local/middaghelpdesk:access'));

        self::assertSame(403, FixtureKernel::handleRequest(Request::create('/ping'))->getStatusCode(), 'the fixture gate refuses a user without its capability');
    }

    public function testEachCallbackDecidesThroughItsOwnGate(): void
    {
        $this->setUser($this->userWith('local/helpdeskfixture:view'));

        self::assertSame(AccessOutcome::Granted, local_helpdeskfixture_decide());
        self::assertNotSame(AccessOutcome::Granted, Kernel::decideForAction(TicketController::class, 'index'));

        $this->setUser($this->userWith('local/middaghelpdesk:access'));

        self::assertNotSame(AccessOutcome::Granted, local_helpdeskfixture_decide());
        self::assertSame(AccessOutcome::Granted, Kernel::decideForAction(TicketController::class, 'index'));
        self::assertNotSame(AccessOutcome::Granted, FixtureKernel::decideForAction(FixtureController::class, 'ping'));
    }

    public function testACapabilityKeyOfOneMapMeansNothingToTheOther(): void
    {
        $this->setUser($this->userWith('local/helpdeskfixture:view', 'local/middaghelpdesk:access'));

        // The help desk's composition with its security ids published; the
        // fixture publishes its checker itself.
        $helpdeskChecker = HelpdeskTestContainer::compile()->get(CapabilityCheckerInterface::class);
        $fixtureChecker = FixtureKernel::container()->get(CapabilityCheckerInterface::class);
        self::assertInstanceOf(CapabilityCheckerInterface::class, $helpdeskChecker);
        self::assertInstanceOf(CapabilityCheckerInterface::class, $fixtureChecker);

        self::assertTrue($helpdeskChecker->isGranted(CapabilityRequirement::from(AccessCapability::KEY)));
        self::assertFalse($helpdeskChecker->isGranted(CapabilityRequirement::from(ViewCapability::KEY)));
        self::assertTrue($fixtureChecker->isGranted(CapabilityRequirement::from(ViewCapability::KEY)));
        self::assertFalse($fixtureChecker->isGranted(CapabilityRequirement::from(AccessCapability::KEY)));
    }

    /**
     * A user with a role at system context that holds only the given capabilities.
     */
    private function userWith(string ...$capabilities): stdClass
    {
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $system = context_system::instance();
        $role = $generator->create_role();

        foreach ($capabilities as $capability) {
            assign_capability($capability, CAP_ALLOW, $role, $system->id, true);
        }

        role_assign($role, $user->id, $system->id);
        accesslib_clear_all_caches_for_unit_testing();

        return $user;
    }
}
