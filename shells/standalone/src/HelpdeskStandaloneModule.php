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

namespace Middag\Demo\Helpdesk\Shell\Standalone;

use Middag\Demo\Helpdesk\Persistence\HelpdeskModelSlotBinder;
use Middag\Demo\Helpdesk\Shell\Standalone\Hook\DemoHookfileLoader;
use Middag\Framework\Kernel\Module\AbstractModule;
use Symfony\Component\DependencyInjection\Attribute\Exclude;

/**
 * The standalone shell module, listed after HelpdeskModule. boot() writes the
 * HelpdeskModel slot through the domain's binder (only the owner of a
 * composition writes its boot slots) and loads the standalone
 * hookfiles of `shells/standalone/hooks/`.
 */
#[Exclude]
final class HelpdeskStandaloneModule extends AbstractModule
{
    protected const MODULE_IDNUMBER = 'helpdesk_standalone';

    protected const REQUIRES = ['helpdesk'];

    protected const VERSION = '0.5.0';

    public function boot(): void
    {
        $binder = $this->container?->get(HelpdeskModelSlotBinder::class);

        if ($binder instanceof HelpdeskModelSlotBinder) {
            $binder->bind();
        }

        $hookfiles = $this->container?->get(DemoHookfileLoader::class);

        if ($hookfiles instanceof DemoHookfileLoader) {
            foreach ($hookfiles->discover() as $path) {
                $hookfiles->load($path);
            }
        }
    }
}
