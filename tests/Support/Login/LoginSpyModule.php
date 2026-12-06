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

namespace Middag\Demo\Helpdesk\Tests\Support\Login;

use Middag\Framework\Kernel\Module\AbstractModule;
use Symfony\Component\DependencyInjection\Attribute\Exclude;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\PasswordHasher\PasswordHasherInterface;

/**
 * Test-only module: binds {@see SpyPasswordHasher} as the password hasher, so
 * a login test reads the calls the controller made.
 */
#[Exclude]
final class LoginSpyModule extends AbstractModule
{
    protected const MODULE_IDNUMBER = 'test_login_spy';

    protected const REQUIRES = ['helpdesk_standalone'];

    public function build(ContainerBuilder $container): void
    {
        $container->register(SpyPasswordHasher::class, SpyPasswordHasher::class)->setPublic(true);
        $container->setAlias(PasswordHasherInterface::class, SpyPasswordHasher::class)->setPublic(true);
    }
}
