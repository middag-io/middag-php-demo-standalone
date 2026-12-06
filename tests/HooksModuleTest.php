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

use Middag\Demo\Helpdesk\HelpdeskModule;
use Middag\Demo\Helpdesk\Tests\Support\DemoTestCase;
use Middag\Framework\Kernel\Contract\HookManagerInterface;
use Middag\Framework\Kernel\Manager\HookManager;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;

/**
 * Hooks (instance HookManager + HookFacade) and the AbstractModule lifecycle:
 * priority-ordered filter chains, action registration, page-props filtering
 * end-to-end, per-instance isolation, and module metadata + boot wiring.
 *
 * @internal
 */
#[CoversNothing]
final class HooksModuleTest extends DemoTestCase
{
    #[Test]
    public function filterChainRespectsPriorityOrder(): void
    {
        // prio 5 strips "[draft]", prio 10 trims + collapses whitespace.
        self::assertSame('a b', $this->hooks()->applyFilters('demo.ticket.subject', '  [draft]   a   b  '));
    }

    #[Test]
    public function createdActionIsRegistered(): void
    {
        self::assertTrue($this->hooks()->hasAction('demo.ticket.created'));
    }

    #[Test]
    public function pageFilterHookTransformsEmittedContract(): void
    {
        $payload = $this->json($this->handle('GET', '/ui/page'));
        self::assertSame('Filtered by the demo.ui.page hook', $payload['page']['subtitle']);
    }

    #[Test]
    public function theStandaloneHookfileAddsItsFilterAtBoot(): void
    {
        // shells/standalone/hooks/subject-length.php caps the subject at 200 characters (priority 20).
        self::assertSame(200, mb_strlen((string) $this->hooks()->applyFilters('demo.ticket.subject', str_repeat('x', 300))));
    }

    #[Test]
    public function moduleExposesLifecycleMetadata(): void
    {
        $module = new HelpdeskModule();
        self::assertSame('helpdesk', $module->getName());
        self::assertSame('0.5.0', $module->getVersion());
        self::assertTrue($module->isEnabled());
        self::assertSame([], $module->getDependencies());
        self::assertSame(self::projectRoot() . '/domain', $module->getPath(), 'the module directory is the domain folder, the discovery resource');
    }

    #[Test]
    public function hookManagerInstancesDoNotShareState(): void
    {
        $a = new HookManager();
        $b = new HookManager();

        $a->addFilter('x', static fn (string $v): string => $v . 'A');

        self::assertSame('zA', $a->applyFilters('x', 'z'));
        self::assertSame('z', $b->applyFilters('x', 'z'));
    }

    private function hooks(): HookManagerInterface
    {
        return $this->service(HookManagerInterface::class);
    }
}
