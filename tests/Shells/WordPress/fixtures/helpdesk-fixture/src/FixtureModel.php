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

use Middag\Framework\Persistence\Model;
use Middag\Framework\Persistence\OwnsModelSlot;
use Symfony\Component\DependencyInjection\Attribute\Exclude;

/**
 * The fixture's Model base, with its own slot.
 */
#[Exclude]
abstract class FixtureModel extends Model
{
    use OwnsModelSlot;
}
