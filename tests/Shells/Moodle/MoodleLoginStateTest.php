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
use core\session\manager;
use core\user;
use FilesystemIterator;
use Middag\Demo\Helpdesk\Tests\Shells\Moodle\Support\HelpdeskTestContainer;
use Middag\Framework\Http\Contract\AuthenticatorInterface;
use Middag\Framework\Http\HttpKernelFactory;
use Middag\Moodle\Http\Security\MoodleAuthenticator;
use PhpToken;
use PHPUnit\Framework\Attributes\CoversNothing;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * The login states of DEMO-002 ("Security per target", Login) on the
 * help-desk composition: the authenticator the plugin binds answers "login
 * required" for a user Moodle still holds at a step (a forced password
 * change, a site policy not agreed to, a profile not fully set up) and for a
 * user suspended during the session; and no shell file calls require_login()
 * (rule 13).
 *
 * A pending second factor is not here: Moodle's PHPUnit runs without cookies,
 * and on a cookieless entry Moodle asks no second factor. The adapter proves
 * it over HTTP (middag-io/moodle, MoodleSecondFactorTest).
 *
 * Runs in Moodle's PHPUnit against the installed plugin, never in the root
 * suite (phpunit.xml excludes it).
 *
 * @internal
 */
#[CoversNothing]
final class MoodleLoginStateTest extends advanced_testcase
{
    public function testAUserWithNoPendingStepIsLoggedIn(): void
    {
        $this->resetAfterTest();
        $this->setUser($this->getDataGenerator()->create_user());

        self::assertTrue($this->check());
    }

    public function testAGuestIsNotLoggedIn(): void
    {
        $this->resetAfterTest();
        $this->setGuestUser();

        self::assertFalse($this->check());
    }

    public function testAForcedPasswordChangeIsLoginRequired(): void
    {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        set_user_preference('auth_forcepasswordchange', 1, $user);
        $this->setUser($user);

        self::assertFalse($this->check());
    }

    public function testAnUnacceptedSitePolicyIsLoginRequired(): void
    {
        $this->resetAfterTest();
        set_config('sitepolicyhandler', '');
        set_config('sitepolicy', 'https://example.com/policy');
        $this->setUser($this->getDataGenerator()->create_user(['policyagreed' => 0]));

        self::assertFalse($this->check());
    }

    public function testAUserNotFullySetUpIsLoginRequired(): void
    {
        global $DB;

        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $DB->set_field('user', 'email', '', ['id' => $user->id]);
        $this->setUser($DB->get_record('user', ['id' => $user->id]));

        self::assertFalse($this->check());
    }

    public function testAUserSuspendedDuringTheSessionIsLoginRequired(): void
    {
        global $CFG, $DB;

        require_once $CFG->dirroot . '/user/lib.php';

        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        self::assertTrue($this->check());

        // Suspended as Moodle's user editing page does it: the flag, then every
        // session of the user ends, so the next request arrives without one.
        // Moodle 5.3 deprecates user_update_user() for \core\user::update_user().
        method_exists(user::class, 'update_user')
            ? user::update_user((object) ['id' => $user->id, 'suspended' => 1], false, false)
            : user_update_user((object) ['id' => $user->id, 'suspended' => 1], false, false);
        manager::destroy_user_sessions((int) $user->id);
        manager::init_empty_session();
        self::assertSame(1, (int) $DB->get_field('user', 'suspended', ['id' => $user->id]));

        self::assertFalse($this->check());
    }

    public function testNoShellFileCallsRequireLogin(): void
    {
        global $CFG;

        $calls = [];
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($CFG->dirroot . '/local/middaghelpdesk', FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            $path = $file->getPathname();
            if ($file->getExtension() !== 'php' || str_contains($path, '/vendor/') || str_contains($path, '/domain/')) {
                continue;
            }

            foreach (PhpToken::tokenize((string) file_get_contents($path)) as $token) {
                if ($token->is(T_STRING) && strtolower($token->text) === 'require_login') {
                    $calls[] = $path;
                }
            }
        }

        self::assertSame([], $calls);
    }

    /**
     * Runs the plugin's authenticator on a fresh main request of a session
     * entry, as the kernel does for a page.
     */
    private function check(): bool
    {
        $container = HelpdeskTestContainer::compile();
        $authenticator = $container->get(AuthenticatorInterface::class);
        $stack = $container->get(HttpKernelFactory::REQUEST_STACK_ID);
        self::assertInstanceOf(MoodleAuthenticator::class, $authenticator);
        self::assertInstanceOf(RequestStack::class, $stack);

        $request = Request::create('/local/middaghelpdesk/index.php/tickets');
        $stack->push($request);

        $authenticator->markEntry(new RequestEvent($this->createMock(HttpKernelInterface::class), $request, HttpKernelInterface::MAIN_REQUEST));

        try {
            return $authenticator->check();
        } finally {
            $stack->pop();
        }
    }
}
