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

use Middag\Demo\Helpdesk\Shell\WordPress\Security\RoleInstaller;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WP_Role;

/**
 * The activation step of the shell is idempotent: the adapter may run it in
 * more than one pass, and a second run leaves the role and the grants of
 * "Default grants" as the first one wrote them.
 *
 * @internal
 */
#[CoversNothing]
final class RoleInstallerTest extends TestCase
{
    #[Test]
    public function aSecondInstallChangesNothing(): void
    {
        RoleInstaller::install();
        $first = $this->grants();

        RoleInstaller::install();

        self::assertSame($first, $this->grants());
        self::assertSame(['middag_helpdesk_access' => true, 'read' => true], $first[RoleInstaller::AGENT_ROLE]);
        self::assertTrue($first['administrator']['middag_helpdesk_supervise'] ?? false);
    }

    /**
     * @return array<string, array<string, bool>>
     */
    private function grants(): array
    {
        $grants = [];

        foreach ([RoleInstaller::AGENT_ROLE, 'administrator'] as $name) {
            $role = get_role($name);
            self::assertInstanceOf(WP_Role::class, $role);
            $capabilities = array_map(boolval(...), $role->capabilities);
            ksort($capabilities);
            $grants[$name] = $capabilities;
        }

        return $grants;
    }
}
