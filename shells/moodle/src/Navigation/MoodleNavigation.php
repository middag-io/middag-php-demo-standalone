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

/**
 * middag-io/demo-standalone — standalone proof harness for the MIDDAG OSS stack.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Demo\Helpdesk\Shell\Moodle\Navigation;

use Middag\Demo\Helpdesk\Page\HelpdeskNavigationRegistry;
use Middag\Demo\Helpdesk\Shell\Moodle\Kernel;
use Middag\Framework\Http\Auth\CapabilityRequirement;
use Middag\Framework\Http\Contract\CapabilityCheckerInterface;
use Middag\Moodle\Http\Contract\RouterInterface;
use Symfony\Component\DependencyInjection\Attribute\Exclude;

/**
 * The app navigation registry of the adapter's shared props on Moodle: the
 * help desk's items whose routes this plugin serves, with the capability keys
 * of the map the user holds. Built per page, by the container's factory; the
 * capabilities are asked of the checker only when the tree is built, so a
 * request that never renders the navigation (a refused one, a JSON answer)
 * reads none.
 */
#[Exclude]
final class MoodleNavigation
{
    private function __construct() {}

    public static function registry(RouterInterface $router, CapabilityCheckerInterface $checker): HelpdeskNavigationRegistry
    {
        $held = static fn (): array => array_values(array_filter(
            array_keys(Kernel::CAPABILITIES),
            static fn (string $key): bool => $checker->isGranted(CapabilityRequirement::from($key)),
        ));

        return HelpdeskNavigationRegistry::forApp($router, $held, array_keys($router->getRoutes()->all()));
    }
}
