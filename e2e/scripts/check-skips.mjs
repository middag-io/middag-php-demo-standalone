#!/usr/bin/env node
// SPDX-License-Identifier: Apache-2.0
// SPDX-FileCopyrightText: 2026 MIDDAG

/**
 * Fails when a spec skips or parks a test without naming the differences
 * catalog entry that allows it (DEMO-004): every line of e2e/ that matches
 * test.skip, test.fixme or .skip( must carry an id of targets/differences.ts.
 * CI runs it before the suite: node e2e/scripts/check-skips.mjs
 */
import { readFileSync, readdirSync, statSync } from 'node:fs';
import { join, relative } from 'node:path';
import { fileURLToPath } from 'node:url';

const E2E = fileURLToPath(new URL('..', import.meta.url));
const CATALOG = join(E2E, 'targets', 'differences.ts');
const SELF = fileURLToPath(import.meta.url);
const SKIP = /test\.skip|test\.fixme|\.skip\(/;
const SKIPPED_DIRS = new Set(['node_modules', 'playwright-report', 'test-results', 'fixtures']);

const ids = [...readFileSync(CATALOG, 'utf8').matchAll(/\bid:\s*'([^']+)'/g)].map((m) => m[1]);
if (ids.length === 0) {
  console.error(`check-skips: no id found in ${relative(E2E, CATALOG)}`);
  process.exit(1);
}

/** @returns {string[]} */
function sources(dir) {
  return readdirSync(dir).flatMap((name) => {
    const path = join(dir, name);
    if (statSync(path).isDirectory()) {
      return SKIPPED_DIRS.has(name) ? [] : sources(path);
    }

    return /\.(ts|js|mjs)$/.test(name) && path !== SELF && path !== CATALOG ? [path] : [];
  });
}

const offenders = [];
for (const file of sources(E2E)) {
  readFileSync(file, 'utf8')
    .split('\n')
    .forEach((line, index) => {
      if (SKIP.test(line) && !ids.some((id) => line.includes(id))) {
        offenders.push(`${relative(E2E, file)}:${index + 1}: ${line.trim()}`);
      }
    });
}

if (offenders.length > 0) {
  console.error('check-skips: these skips cite no id of targets/differences.ts:');
  for (const offender of offenders) console.error(`  ${offender}`);
  process.exit(1);
}

console.log(`check-skips: every skip cites a catalog id (${ids.length} ids).`);
