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

namespace Middag\Demo\Helpdesk\Form;

use Middag\Demo\Helpdesk\Entity\Customer;
use Middag\Demo\Helpdesk\Persistence\Repository\CustomerRepository;
use Middag\Framework\Form\Contract\EntitySourceInterface;

/**
 * Entity source feeding a ticket form's customer entity-picker. Backed by the
 * data-mapper {@see CustomerRepository} (proving the picker works over either ORM
 * paradigm). The ticket form reads it as `helpdesk_customers`.
 */
final readonly class CustomerEntitySource implements EntitySourceInterface
{
    public function __construct(private CustomerRepository $customers) {}

    /** @return array<int, array{value: mixed, label: string}> */
    public function resolve(string $search = '', int $limit = 20): array
    {
        return array_map(
            static fn (Customer $c): array => [
                'value' => $c->getId(),
                'label' => $c->company !== null ? sprintf('%s (%s)', $c->name, $c->company) : $c->name,
            ],
            $this->customers->search($search, $limit),
        );
    }
}
