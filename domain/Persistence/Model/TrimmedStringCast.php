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

use Middag\Framework\Persistence\Contract\CastsAttributes;
use Middag\Framework\Persistence\Model;
use Symfony\Component\DependencyInjection\Attribute\Exclude;

/**
 * Attribute cast (CastInterface) that trims a string on write and on read, so a
 * stray space in a comment author never reaches the timeline.
 */
#[Exclude]
final class TrimmedStringCast implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): mixed
    {
        return \is_string($value) ? trim($value) : $value;
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): mixed
    {
        return \is_string($value) ? trim($value) : $value;
    }
}
