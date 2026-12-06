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

use Middag\Demo\Helpdesk\Entity\Agent;
use Middag\Demo\Helpdesk\Persistence\Repository\AgentRepository;
use Middag\Framework\Form\Contract\EntitySourceInterface;

/**
 * Entity source feeding a ticket form's assignee entity-picker. Backed by the
 * data-mapper {@see AgentRepository}. The ticket form reads it as the
 * `helpdesk_agents` source.
 */
final readonly class AgentEntitySource implements EntitySourceInterface
{
    public function __construct(private AgentRepository $agents) {}

    /** @return array<int, array{value: mixed, label: string}> */
    public function resolve(string $search = '', int $limit = 20): array
    {
        $term = mb_strtolower(trim($search));
        $agents = array_filter(
            $this->agents->latest(),
            static fn (Agent $a): bool => $term === '' || str_contains(mb_strtolower($a->name), $term),
        );

        return array_map(
            static fn (Agent $a): array => [
                'value' => $a->getId(),
                'label' => sprintf('%s (%s)', $a->name, $a->role),
            ],
            array_slice(array_values($agents), 0, $limit),
        );
    }
}
