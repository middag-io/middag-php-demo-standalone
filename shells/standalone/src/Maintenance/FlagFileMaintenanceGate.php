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

namespace Middag\Demo\Helpdesk\Shell\Standalone\Maintenance;

use Middag\Demo\Helpdesk\Shell\Standalone\Config\DemoEnv;
use Middag\Framework\Kernel\Contract\MaintenanceGateInterface;
use Symfony\Component\DependencyInjection\Attribute\Exclude;

/**
 * The standalone maintenance state: a flag file under `var/`, because no host
 * holds it. `MAINTENANCE_FLAG` moves the file, so two servers over one
 * checkout (the E2E main and fault servers) keep their own state.
 */
#[Exclude]
final readonly class FlagFileMaintenanceGate implements MaintenanceGateInterface
{
    public function __construct(private string $flagFile) {}

    public function isUnderMaintenance(): bool
    {
        return is_file(DemoEnv::get('MAINTENANCE_FLAG') ?? $this->flagFile);
    }
}
