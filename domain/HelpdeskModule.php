<?php

declare(strict_types=1);

/**
 * middag-io/demo-standalone — standalone proof harness for the MIDDAG OSS stack.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Demo\Helpdesk;

use Middag\Demo\Helpdesk\Hook\TicketHooks;
use Middag\Framework\Kernel\Module\AbstractModule;
use Symfony\Component\DependencyInjection\Attribute\Exclude;

/**
 * The one module of the help-desk domain. Each target lists it in its closed
 * module list, followed by the target's own module; its directory is the
 * resource of the composition's one discovery.
 *
 * At boot it registers the domain's string hooks. The framework's hook
 * registers (`HookRegisterInterface::register()`) are static and cannot use an
 * injected `HookManagerInterface`, so the domain hooks are a service that the
 * module reads by id (tagged `middag.host_entry`).
 */
#[Exclude]
final class HelpdeskModule extends AbstractModule
{
    protected const MODULE_IDNUMBER = 'helpdesk';

    protected const VERSION = '0.5.0';

    public function boot(): void
    {
        $hooks = $this->container?->get(TicketHooks::class);

        if ($hooks instanceof TicketHooks) {
            $hooks->register();
        }
    }
}
