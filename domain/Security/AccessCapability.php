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

namespace Middag\Demo\Helpdesk\Security;

use Middag\Framework\Http\Auth\CapabilityReference;
use Middag\Framework\Http\Contract\CapabilityDefinitionInterface;

/**
 * `helpdesk:access`: works the help desk (tickets, customers, attachments, the
 * dashboard and the API).
 */
final readonly class AccessCapability implements CapabilityDefinitionInterface
{
    public const string KEY = 'helpdesk:access';

    public function capabilityReference(): CapabilityReference
    {
        return new CapabilityReference(self::KEY);
    }

    public function capabilityOptions(): array
    {
        return [];
    }
}
