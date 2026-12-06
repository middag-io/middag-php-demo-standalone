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

use Closure;
use Middag\Demo\Helpdesk\Persistence\Model\HelpdeskModel;
use Middag\Demo\Helpdesk\Security\AccessCapability;
use Middag\Demo\Helpdesk\Security\SuperviseCapability;
use Middag\Demo\Helpdesk\Shell\Moodle\Facade\HelpdeskFacade;
use Middag\Moodle\Runtime\Kernel as MoodleKernel;
use Psr\Container\ContainerInterface;
use Symfony\Component\DependencyInjection\Attribute\Exclude;

/**
 * The help-desk product's kernel on Moodle (MDL-026). Every entry script,
 * callback and task of the plugin calls a static method of this class, and
 * the adapter's base kernel keeps one instance per product class, so a
 * callback of the help-desk never reads the kernel of another product.
 */
#[Exclude]
final class Kernel extends MoodleKernel
{
    /** The plugin's frankenstyle component. */
    public const string COMPONENT = 'local_middaghelpdesk';

    /** The entry script every route of the domain is a path under. */
    public const string ENTRY = '/local/middaghelpdesk/index.php';

    /**
     * The capability map (DEMO-002, rule 8): each definition of domain/Security
     * onto the plugin's own Moodle capability of db/access.php, a bijection.
     *
     * @var array<string, string>
     */
    public const array CAPABILITIES = [
        AccessCapability::KEY => 'local/middaghelpdesk:access',
        SuperviseCapability::KEY => 'local/middaghelpdesk:supervise',
    ];

    protected static function componentName(): string
    {
        return self::COMPONENT;
    }

    protected static function facadeBase(): string
    {
        return HelpdeskFacade::class;
    }

    protected static function modelBase(): string
    {
        return HelpdeskModel::class;
    }

    protected static function builder(): Closure
    {
        return Bootstrap::build(...);
    }

    protected static function modules(ContainerInterface $container): array
    {
        return Bootstrap::modules($container);
    }
}
