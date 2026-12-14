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

namespace HelpdeskFixture;

use Middag\Framework\Kernel\Facade\AbstractFacade;
use Symfony\Component\DependencyInjection\Attribute\Exclude;

/**
 * The fixture's facade base, with its own slot.
 */
#[Exclude]
abstract class FixtureFacade extends AbstractFacade
{
    protected static function facadeSlot(): string
    {
        return self::class;
    }
}
