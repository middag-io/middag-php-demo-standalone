<?php

// SPDX-License-Identifier: GPL-2.0-or-later
// SPDX-FileCopyrightText: 2026 MIDDAG

declare(strict_types=1);

/**
 * middag-io/demo-helpdesk-wordpress — the MIDDAG help desk as a WordPress plugin.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     GPL-2.0-or-later
 */

namespace Middag\Demo\Helpdesk\Shell\WordPress;

use Middag\Demo\Helpdesk\Shell\WordPress\Translation\HelpdeskDomainTranslator;
use Middag\Framework\Kernel\Module\AbstractModule;
use Middag\Framework\Translation\TranslationProbeInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The shell's module, found by discovery of src/ and loaded after the
 * domain's HelpdeskModule, which it requires (WP-011). build() decorates the
 * bound translator so the domain `helpdesk` reads the plugin's text domain;
 * boot() writes nothing, because the adapter's base kernel writes the boot
 * slots (DEMO-002, rule 7).
 */
final class HelpdeskWordPressModule extends AbstractModule
{
    protected const MODULE_IDNUMBER = 'helpdesk_wordpress';

    protected const REQUIRES = ['helpdesk'];

    protected const VERSION = '0.5.0';

    public function build(ContainerBuilder $container): void
    {
        $container->register(HelpdeskDomainTranslator::class, HelpdeskDomainTranslator::class)
            ->setDecoratedService(TranslatorInterface::class)
            ->setArguments([new Reference('.inner')]);
        $container->setAlias(TranslationProbeInterface::class, HelpdeskDomainTranslator::class);
    }
}
