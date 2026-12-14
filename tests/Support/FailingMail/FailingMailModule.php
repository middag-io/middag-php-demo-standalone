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

namespace Middag\Demo\Helpdesk\Tests\Support\FailingMail;

use Middag\Framework\Kernel\Module\AbstractModule;
use Symfony\Component\DependencyInjection\Attribute\Exclude;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\Mailer\MailerInterface;

/**
 * Test-only module: binds {@see FailingMailer} as the mailer, so a test proves
 * what a failing mail transport does to the domain.
 */
#[Exclude]
final class FailingMailModule extends AbstractModule
{
    protected const MODULE_IDNUMBER = 'test_mail_failing';

    protected const REQUIRES = ['helpdesk_standalone'];

    public function build(ContainerBuilder $container): void
    {
        $container->register(FailingMailer::class, FailingMailer::class)->setPublic(true);
        $container->setAlias(MailerInterface::class, FailingMailer::class)->setPublic(true);
    }
}
