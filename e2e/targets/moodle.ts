// SPDX-License-Identifier: Apache-2.0
// SPDX-FileCopyrightText: 2026 MIDDAG

import { execFileSync } from 'node:child_process';
import { existsSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { expect, type APIRequestContext, type Page } from '@playwright/test';
import type { Credentials, E2ETarget, RecurringCommandName } from './contract';

/**
 * The Moodle target: the help desk installed as local_middaghelpdesk on a
 * Moodle site that is already serving (the CI job installs it, seeds it and
 * serves it with PHP's built-in server; MOODLE_URL is its wwwroot). Every route of the
 * domain is a path under the plugin's entry script. Login is Moodle's own
 * screen, by email (the site sets $CFG->authloginviaemail). The queue is
 * Moodle's adhoc task table, drained by admin/cli/adhoc_task.php, and a
 * recurring command is fired by running its scheduled task now with
 * admin/cli/scheduled_task.php. MOODLE_PHP runs Moodle's CLI (default
 * `php`, with MOODLE_DIR as the dirroot).
 */
const ROOT = fileURLToPath(new URL('../../', import.meta.url));
const URL_ = process.env.MOODLE_URL ?? 'http://127.0.0.1:8000';
const MOODLE_DIR = process.env.MOODLE_DIR ?? '';
const COMMAND = (process.env.MOODLE_PHP ?? 'php').split(' ').filter((part) => part !== '');

/** The scheduled task of each recurring command (shells/moodle/classes/task). */
const TASKS: Readonly<Record<RecurringCommandName, string>> = {
  SweepSlaCommand: '\\local_middaghelpdesk\\task\\sweep_sla_task',
  RemindStaleTicketsCommand: '\\local_middaghelpdesk\\task\\remind_stale_tickets_task',
};

const password = (): string => process.env.DEMO_USER_PASSWORD ?? '';

/** Runs a Moodle CLI script of the site under test. */
function runCli(script: string, ...args: string[]): string {
  if (MOODLE_DIR === '') {
    throw new Error('Set MOODLE_DIR to the dirroot of the Moodle site under test.');
  }
  // Moodle 5.1+ keeps admin/ under public/.
  const dirroot = existsSync(`${MOODLE_DIR}/public`) ? `${MOODLE_DIR}/public` : MOODLE_DIR;
  const [binary, ...prefix] = COMMAND;

  return execFileSync(binary, [...prefix, `${dirroot}/${script}`, ...args], {
    cwd: ROOT,
    env: process.env,
    encoding: 'utf8',
    timeout: 120_000,
  });
}

export const moodle: E2ETarget = {
  id: 'moodle',
  baseURL: URL_,
  routePrefix: '/local/middaghelpdesk/index.php',
  loginPath: '/login/index.php',
  users: {
    get supervisor(): Credentials {
      return { email: 'demo@middag.io', password: password(), name: 'Help desk Supervisor' };
    },
    get agent(): Credentials {
      return { email: 'agent@middag.io', password: password(), name: 'Help desk Agent' };
    },
    get plain(): Credentials {
      return { email: 'plain@middag.io', password: password(), name: 'Help desk Plain' };
    },
  },

  async submitLogin(page: Page, user: Credentials): Promise<void> {
    // Submit only once the login page has no request in flight. Its own
    // scripts call lib/ajax/service.php with the new session cookie; a call
    // that reaches the server after the login has regenerated the session id
    // finds the old session destroyed, gets a fresh session flagged as timed
    // out, and its Set-Cookie replaces the signed-in cookie ("Your session
    // has timed out").
    await page.goto('/login/index.php', { waitUntil: 'networkidle' });
    await page.locator('#username').fill(user.email);
    await page.locator('#password').fill(user.password);
    await page.locator('#loginbtn').click();
  },

  async login(page: Page, user: Credentials): Promise<void> {
    await this.submitLogin(page, user);
    await expect(page).not.toHaveURL(/\/login\/index\.php/);
  },

  async logout(page: Page): Promise<void> {
    // Moodle's user menu links to login/logout.php with the sesskey. It is
    // followed with the page's request context (same cookies), not a
    // navigation: the redirect chain of a navigation can be aborted by the
    // page's own scripts of the dashboard it leaves.
    await page.goto('/my/', { waitUntil: 'networkidle' });
    const href = await page.locator('a[href*="/login/logout.php"]').first().getAttribute('href');
    if (!href) {
      throw new Error('No logout link in the Moodle user menu');
    }
    expect((await page.request.get(href)).ok()).toBe(true);
    await page.goto('/my/');
    await expect(page.locator('a[href*="/login/logout.php"]')).toHaveCount(0);
  },

  async writeHeaders(request: APIRequestContext): Promise<Record<string, string>> {
    // The framework hands the sesskey out in the readable XSRF-TOKEN cookie
    // (MoodleXsrfCookieListener); a GET of a page primes it.
    await request.get(`${this.routePrefix}/help`);
    const cookie = (await request.storageState()).cookies.find((c) => c.name === 'XSRF-TOKEN');
    if (!cookie) {
      throw new Error('XSRF-TOKEN cookie not set');
    }

    return { 'X-CSRF-Token': decodeURIComponent(cookie.value) };
  },

  async drainQueue(): Promise<void> {
    // Runs every due adhoc task, the help desk's messenger tasks among them,
    // and returns when none is left.
    runCli('admin/cli/adhoc_task.php', '--execute');
  },

  async runScheduledTask(command: RecurringCommandName): Promise<void> {
    runCli('admin/cli/scheduled_task.php', `--execute=${TASKS[command]}`);
  },

  async scheduledDeclarations(): Promise<string[]> {
    const out = runCli('admin/cli/scheduled_task.php', '--list');

    return (Object.entries(TASKS) as [RecurringCommandName, string][])
      .filter(([, task]) => out.includes(task))
      .map(([command]) => command);
  },

  // The site is already serving (installed, seeded and started by the job):
  // Playwright starts nothing.
  webServers: [],

  // The fixture plugin of tests/Shells/Moodle/fixtures, installed beside the
  // help desk by the job.
  secondPlugin: { routePrefix: '/local/helpdeskfixture/index.php' },

  excludedSpecs: {
    'fault/fault.spec.ts': 'fault-server',
    'fault/mail-outbox.spec.ts': 'fault-server',
    'fault/server-error.spec.ts': 'fault-server',
    'navigation/coverage.spec.ts': 'coverage-catalogue',
  },
};
