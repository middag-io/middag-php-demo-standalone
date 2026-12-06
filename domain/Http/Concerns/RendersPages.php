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

namespace Middag\Demo\Helpdesk\Http\Concerns;

use Middag\Framework\Http\Inertia\InertiaAdapter;
use Middag\Framework\Http\Inertia\InertiaResponse;
use Middag\Ui\Envelope\Contract\ContractEnvelopeInterface;

/**
 * The contract-driven DX for a MIDDAG controller: build a `middag-io/ui`
 * contract, then `return $this->page($contract)`. The server describes the UI;
 * the client renders it.
 *
 * Backed by the framework's `InertiaAdapter::page()`: it folds the envelope into
 * the reserved `contract` prop and derives the component (PageContract → `Page`,
 * Fragment → `Fragment`). The kernel turns the returned InertiaResponse into the
 * HTTP response.
 */
trait RendersPages
{
    /**
     * @param array<string, mixed> $extraProps
     */
    protected function page(ContractEnvelopeInterface $contract, array $extraProps = []): InertiaResponse
    {
        return InertiaAdapter::page($contract, $extraProps);
    }
}
