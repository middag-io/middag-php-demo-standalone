// SPDX-License-Identifier: Apache-2.0
// SPDX-FileCopyrightText: 2026 MIDDAG

import { randomBytes } from 'node:crypto';
import { defineConfig, devices } from '@playwright/test';
import { resolveTarget } from './targets';
import { DIFFERENCES } from './targets/differences';

/**
 * Full-stack E2E for the MIDDAG help-desk demo, run against one target picked
 * by E2E_TARGET (default standalone; an unknown name fails before any test).
 * The target contract (targets/) gives the base URL, the login, the triggers
 * and the servers to start; locally an already-running server is reused, in
 * CI a fresh one is started. The core/ suite is the same on every target; the
 * other folders are the extended suite, which runs on every target but for the
 * specs the target lists in its excludedSpecs.
 */

// The seeded logins read their password from DEMO_USER_PASSWORD and no password
// is a constant: one is generated per run unless the caller set it. The worker
// processes and the web servers inherit it from this process. seed:demo runs
// only with debug on, so debug is set for that one command and the servers
// run as configured.
process.env.DEMO_USER_PASSWORD ||= randomBytes(12).toString('hex');

const target = resolveTarget();
const STORAGE = 'fixtures/.auth/user.json';

// The specs this target does not run, each with the catalog entry that says
// why: an unknown id, or an entry that does not name the target, fails here.
const excluded = Object.entries(target.excludedSpecs).map(([spec, id]) => {
  const entry = DIFFERENCES.find((difference) => difference.id === id);
  if (!entry || (entry.targets !== '*' && !entry.targets.includes(target.id))) {
    throw new Error(`${target.id} excludes ${spec} with "${id}", which is not a differences catalog entry for this target.`);
  }

  return { spec, id, reason: entry.reason };
});
if (excluded.length > 0 && process.env.TEST_WORKER_INDEX === undefined) {
  console.log(`E2E target ${target.id}: specs not run on this target:`);
  for (const { spec, id, reason } of excluded) {
    console.log(`  ${spec} [${id}] ${reason}`);
  }
}

export default defineConfig({
  testDir: '.',
  testIgnore: excluded.map(({ spec }) => `**/${spec}`),
  fullyParallel: true,
  forbidOnly: !!process.env.CI,
  // No retries: a scenario that passes only on a second try is a defect to find.
  retries: 0,
  workers: process.env.CI ? 1 : undefined,
  timeout: 30_000,
  expect: { timeout: 7_000 },
  reporter: process.env.CI
    ? [['github'], ['html', { open: 'never' }]]
    : [['list'], ['html', { open: 'never' }]],
  use: {
    baseURL: target.baseURL,
    trace: 'retain-on-failure',
    screenshot: 'only-on-failure',
    video: 'retain-on-failure',
  },
  projects: [
    { name: 'setup', testMatch: /auth\.setup\.ts/ },
    {
      // The core suite: one test per scenario, signed in per test through the
      // target login. Serial, because the queue and scheduler triggers drain
      // shared host state.
      name: 'core',
      testMatch: /core\/.*\.spec\.ts/,
      fullyParallel: false,
      workers: 1,
      use: { ...devices['Desktop Chrome'] },
    },
    {
      name: 'auth-flows',
      testMatch: /auth\/.*\.spec\.ts/,
      use: { ...devices['Desktop Chrome'] },
    },
    {
      name: 'desktop',
      testMatch: /(navigation|business)\/.*\.spec\.ts/,
      dependencies: ['setup'],
      use: { ...devices['Desktop Chrome'], storageState: STORAGE },
    },
    {
      name: 'mobile',
      testMatch: /(navigation|business)\/.*\.spec\.ts/,
      dependencies: ['setup'],
      use: { ...devices['Pixel 7'], storageState: STORAGE },
    },
    {
      name: 'api',
      testMatch: /api\/.*\.spec\.ts/,
      dependencies: ['setup'],
      use: { storageState: STORAGE },
    },
    {
      name: 'errors',
      testMatch: /errors\/.*\.spec\.ts/,
      use: { ...devices['Desktop Chrome'] },
    },
    {
      // Second server: DEMO_FAULT_MODE=1 on its own database. Serial, because
      // the maintenance flag is server state.
      name: 'fault',
      testMatch: /fault\/.*\.spec\.ts/,
      fullyParallel: false,
      workers: 1,
      use: { ...devices['Desktop Chrome'], baseURL: target.faultURL ?? target.baseURL },
    },
  ],
  webServer: target.webServers.map((server) => ({
    ...server,
    reuseExistingServer: !process.env.CI,
    timeout: 120_000,
    stdout: 'ignore' as const,
    stderr: 'pipe' as const,
  })),
});
