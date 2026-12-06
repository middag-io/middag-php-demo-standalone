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

namespace Middag\Demo\Helpdesk\Fixture\AuthScope;

use Middag\Framework\Http\Auth\CapabilityReference;
use Middag\Framework\Http\Contract\CapabilityDefinitionInterface;

final readonly class ScopedDefinition implements CapabilityDefinitionInterface
{
    public function capabilityReference(): CapabilityReference
    {
        return new CapabilityReference('helpdesk:supervise');
    }

    public function capabilityOptions(): array
    {
        return ['contextlevel' => 'course', 'instanceid' => 2];
    }
}
