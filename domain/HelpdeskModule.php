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

namespace Middag\Demo\Helpdesk;

use Middag\Demo\Helpdesk\Hook\TicketHooks;
use Middag\Framework\Kernel\Module\AbstractModule;
use Symfony\Component\DependencyInjection\Attribute\Exclude;

/**
 * The one module of the help-desk domain. Each target lists it in its closed
 * module list, followed by the target's own module; its directory is the
 * resource of the composition's one discovery.
 *
 * It lists the domain's hook registers in HOOKS; the framework runs them once
 * per boot with the container's `HookManagerInterface`.
 */
#[Exclude]
final class HelpdeskModule extends AbstractModule
{
    protected const MODULE_IDNUMBER = 'helpdesk';

    protected const VERSION = '0.5.0';

    protected const HOOKS = [TicketHooks::class];
}
