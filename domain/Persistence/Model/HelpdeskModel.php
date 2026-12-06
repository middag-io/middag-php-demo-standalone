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

namespace Middag\Demo\Helpdesk\Persistence\Model;

use Middag\Framework\Persistence\Model;
use Middag\Framework\Persistence\OwnsModelSlot;
use Symfony\Component\DependencyInjection\Attribute\Exclude;

/**
 * The base of the help-desk models: its own Model slot, so the
 * help-desk models never share a connection, a dispatcher or global scopes
 * with another product's models. Each composition writes the slot.
 */
#[Exclude]
abstract class HelpdeskModel extends Model
{
    use OwnsModelSlot;
}
