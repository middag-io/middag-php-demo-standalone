#!/usr/bin/env node
// SPDX-License-Identifier: Apache-2.0
// SPDX-FileCopyrightText: 2026 MIDDAG

/**
 * Reads the JSON report of the core suite and fails unless it holds the twelve
 * core scenarios of DEMO-004, each passed on its first run and none skipped:
 * the suite runs without retries, and a flaky result fails. CI runs it after the core step:
 *   node e2e/scripts/check-core-report.mjs <report.json>
 */
import { readFileSync } from 'node:fs';

const EXPECTED = 12;
const file = process.argv[2];
if (!file) {
  console.error('usage: check-core-report.mjs <report.json>');
  process.exit(2);
}

const report = JSON.parse(readFileSync(file, 'utf8'));

/** @returns {{title: string, status: string}[]} */
function specs(suite) {
  const own = (suite.specs ?? []).flatMap((spec) =>
    spec.tests.map((test) => ({ title: spec.title, status: test.status })),
  );
  return [...own, ...(suite.suites ?? []).flatMap(specs)];
}

const all = report.suites.flatMap(specs);
const core = all.filter((s) => /^core \d+: /.test(s.title));
const passed = core.filter((s) => s.status === 'expected');
const numbers = new Set(passed.map((s) => Number(s.title.match(/^core (\d+):/)[1])));

for (const s of core) {
  console.log(`${s.status.padEnd(10)} ${s.title}`);
}

const missing = [];
for (let n = 1; n <= EXPECTED; n++) {
  if (!numbers.has(n)) missing.push(n);
}
if (core.length !== EXPECTED || missing.length > 0) {
  console.error(
    `check-core-report: expected the ${EXPECTED} core scenarios passed, got ${core.length} titles, ${passed.length} passed; missing or not passed: ${missing.join(', ') || 'none'}`,
  );
  process.exit(1);
}
console.log(`check-core-report: all ${EXPECTED} core scenarios passed.`);
