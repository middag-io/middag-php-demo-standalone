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

use Middag\Demo\Helpdesk\HelpdeskModule;
use Middag\Demo\Helpdesk\Shell\Moodle\Bootstrap;
use Middag\Demo\Helpdesk\Shell\Moodle\HelpdeskMoodleModule;
use Middag\Framework\Http\Controller\AbstractController;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The closed lists of the Moodle composition root, on plain PHPUnit: the
 * router reads the routes of every controller of domain/Http and of no other
 * class, and the module list is the domain's module, then the shell's.
 *
 * @internal
 */
#[CoversNothing]
final class BootstrapListsTest extends TestCase
{
    #[Test]
    public function theRouterReadsEveryDomainController(): void
    {
        $controllers = [];

        foreach (glob(\dirname(__DIR__, 3) . '/domain/Http/*.php') ?: [] as $path) {
            $class = 'Middag\Demo\Helpdesk\Http\\' . basename($path, '.php');
            $reflection = new ReflectionClass($class);
            if (!$reflection->isAbstract() && $reflection->isSubclassOf(AbstractController::class)) {
                $controllers[] = $class;
            }
        }

        sort($controllers);

        self::assertNotSame([], $controllers);
        self::assertSame($controllers, Bootstrap::CONTROLLERS);
    }

    #[Test]
    public function theModulesAreTheDomainsThenTheShells(): void
    {
        self::assertSame([HelpdeskModule::class, HelpdeskMoodleModule::class], Bootstrap::MODULES);
    }
}
