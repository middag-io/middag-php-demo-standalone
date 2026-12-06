<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 MIDDAG

declare(strict_types=1);

namespace Middag\Demo\Helpdesk\Shell\Moodle;

use Middag\Demo\Helpdesk\Shell\Moodle\Translation\HelpdeskDomainTranslator;
use Middag\Framework\Kernel\Module\AbstractModule;
use Middag\Framework\Translation\TranslationProbeInterface;
use Symfony\Component\DependencyInjection\Attribute\Exclude;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The shell's module, listed after the domain's HelpdeskModule. Its directory
 * is the src/ that discovery scans. build() decorates the bound translator so
 * the domain `helpdesk` reads the plugin's strings; boot() writes nothing,
 * because the adapter's base kernel writes the boot slots (DEMO-002, rule 7).
 */
#[Exclude]
final class HelpdeskMoodleModule extends AbstractModule
{
    protected const MODULE_IDNUMBER = 'helpdesk_moodle';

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
