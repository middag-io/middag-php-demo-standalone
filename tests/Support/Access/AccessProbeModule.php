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

namespace Middag\Demo\Helpdesk\Tests\Support\Access;

use Middag\Framework\Kernel\Module\AbstractModule;
use Symfony\Component\DependencyInjection\Attribute\Exclude;

/**
 * Test-only module: its directory puts UndeclaredProbeController, a route with
 * no #[Auth], in the composition's discovery. Only the security guarantee
 * tests list it.
 */
#[Exclude]
final class AccessProbeModule extends AbstractModule
{
    protected const MODULE_IDNUMBER = 'test_access_probes';

    protected const REQUIRES = ['helpdesk_standalone'];
}
