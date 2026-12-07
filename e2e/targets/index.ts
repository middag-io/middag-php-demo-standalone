// SPDX-License-Identifier: Apache-2.0
// SPDX-FileCopyrightText: 2026 MIDDAG

import type { E2ETarget } from './contract';
import { moodle } from './moodle';
import { standalone } from './standalone';
import { wordpress } from './wordpress';

export type { E2ETarget, Credentials, RecurringCommandName } from './contract';
export { pathOf, route } from './contract';
export { differs } from './differences';

/** The filled-in targets, by E2E_TARGET value. */
const TARGETS: Readonly<Record<string, E2ETarget>> = { standalone, moodle, wordpress };

/** The target named by E2E_TARGET (default standalone); an unknown name throws. */
export function resolveTarget(name: string = process.env.E2E_TARGET ?? 'standalone'): E2ETarget {
  const target = TARGETS[name];
  if (!target) {
    throw new Error(`Unknown E2E_TARGET "${name}". Known targets: ${Object.keys(TARGETS).join(', ')}.`);
  }

  return target;
}

/** The target of this run. */
export const target: E2ETarget = resolveTarget();
