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

use Middag\Framework\Persistence\Contract\EntityInterface;

/**
 * Builds an `id => display-label` map from a list of data-mapper entities.
 *
 * Each entity exposes `toArray()` with `id` + `name` keys (the demo's
 * Agent/Customer/SlaPolicy entities all do). Controllers use this to resolve the
 * foreign-key ids on active-record tickets into human names in one request — the
 * dual-ORM read idiom the help-desk demo proves.
 */
trait MapsEntityLabels
{
    /**
     * @param list<EntityInterface> $entities
     *
     * @return array<int, string>
     */
    private function idLabelMap(array $entities): array
    {
        $map = [];
        foreach ($entities as $entity) {
            /** @var array<string, mixed> $data */
            $data = $entity->toArray();
            $map[(int) ($data['id'] ?? 0)] = (string) ($data['name'] ?? '');
        }

        return $map;
    }
}
