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

namespace Middag\Demo\Helpdesk\Tests\Support\Container\Faulty;

use Middag\Framework\Kernel\Module\AbstractModule;
use RuntimeException;
use Symfony\Component\DependencyInjection\Attribute\Exclude;

/**
 * Test-only module that refuses to boot.
 */
#[Exclude]
final class FaultyModule extends AbstractModule
{
    protected const MODULE_IDNUMBER = 'faulty';

    public function boot(): void
    {
        throw new RuntimeException('The faulty module refuses to boot.');
    }
}
