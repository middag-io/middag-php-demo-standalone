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

namespace Middag\Demo\Helpdesk\Tests\Support\Container;

use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;

/**
 * Fails every FailingProbeCommand without retry, so the worker sends it to the
 * failure transport.
 */
#[AsMessageHandler]
final class FailingProbeCommandHandler
{
    public function __invoke(FailingProbeCommand $command): never
    {
        throw new UnrecoverableMessageHandlingException('The probe failed: ' . $command->reason);
    }
}
