// SPDX-License-Identifier: Apache-2.0
// SPDX-FileCopyrightText: 2026 MIDDAG

import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';
import { expect, type APIRequestContext, type Page } from '@playwright/test';
import type { Credentials, E2ETarget, RecurringCommandName } from './contract';

/**
 * The standalone target: the PHP built-in server on a fresh SQLite database,
 * the shell's own /login, the Doctrine transport drained until idle by a test-only script,
 * and the recurring commands fired by a test-only script. E2E_PORT moves the
 * server off :8080; the fault server listens on E2E_FAULT_PORT (default the
 * next port).
 */
const ROOT = fileURLToPath(new URL('../../', import.meta.url));
const SHELL = `${ROOT}shells/standalone`;
const PORT = Number(process.env.E2E_PORT ?? 8080);
const FAULT_PORT = Number(process.env.E2E_FAULT_PORT ?? PORT + 1);
const DATABASE_URL = `pdo-sqlite:///${SHELL}/var/demo.sqlite`;
const FAULT_DATABASE_URL = `pdo-sqlite:///${SHELL}/var/fault.sqlite`;

// The seeded logins read their password from DEMO_USER_PASSWORD (set by
// playwright.config.ts, inherited by the workers).
const password = (): string => process.env.DEMO_USER_PASSWORD ?? '';

/** Runs the console of the shell against the database of the main server. */
function runConsole(...args: string[]): string {
  return execFileSync('php', [`${SHELL}/bin/console`, ...args], {
    cwd: ROOT,
    env: { ...process.env, DATABASE_URL },
    encoding: 'utf8',
    timeout: 60_000,
  });
}

/** Runs a test-only script of this target against the database of the main server, or of the given one. */
function runScript(script: string, ...args: string[]): string {
  return runScriptOn(DATABASE_URL, script, ...args);
}

function runScriptOn(database: string, script: string, ...args: string[]): string {
  return execFileSync('php', [`${ROOT}e2e/targets/standalone/${script}`, ...args], {
    cwd: ROOT,
    env: { ...process.env, DATABASE_URL: database },
    encoding: 'utf8',
    timeout: 60_000,
  });
}

/** The command that seeds a fresh database and serves it. */
function serve(database: string, port: number): string {
  return `cd .. && rm -f shells/standalone/var/${database} && php shells/standalone/bin/console install:db && APP_DEBUG=1 php shells/standalone/bin/console seed:demo && php -S localhost:${port} -t shells/standalone/public shells/standalone/public/index.php`;
}

export const standalone: E2ETarget = {
  id: 'standalone',
  baseURL: `http://localhost:${PORT}`,
  faultURL: `http://localhost:${FAULT_PORT}`,
  routePrefix: '',
  loginPath: '/login',
  users: {
    get supervisor(): Credentials {
      return { email: 'demo@middag.io', password: password(), name: 'Demo User' };
    },
    get agent(): Credentials {
      return { email: 'agent@middag.io', password: password(), name: 'Agent User' };
    },
    get plain(): Credentials {
      return { email: 'plain@middag.io', password: password(), name: 'Plain User' };
    },
  },

  async submitLogin(page: Page, user: Credentials): Promise<void> {
    await page.goto('/login');
    // Anchored: a "Show password" toggle also carries the word "password".
    await page.getByLabel(/^e-?mail/i).fill(user.email);
    await page.getByLabel(/^password/i).fill(user.password);
    // The form posts through Inertia: wait for the answer of the login POST,
    // then for the visit it redirects to, so the session cookie is final.
    await Promise.all([
      page.waitForResponse((r) => r.request().method() === 'POST' && new URL(r.url()).pathname === '/login'),
      page.getByRole('button', { name: /sign in|entrar|log\s?in/i }).click(),
    ]);
    await page.waitForLoadState('networkidle');
  },

  async login(page: Page, user: Credentials): Promise<void> {
    await this.submitLogin(page, user);
    await expect(page).not.toHaveURL(/\/login/);
  },

  async logout(page: Page, user: Credentials): Promise<void> {
    // The account menu of the app header, named by the user, holds the logout.
    await page.goto('/');
    const account = page.getByRole('button', { name: new RegExp(user.name, 'i') });
    await account.click();
    await page.getByRole('menuitem', { name: /log\s?out|sign out|sair/i })
      .or(page.getByRole('button', { name: /log\s?out|sign out|sair/i }))
      .or(page.getByRole('link', { name: /log\s?out|sign out|sair/i }))
      .first()
      .click();
    await expect(page).toHaveURL(/\/login/);
  },

  async writeHeaders(request: APIRequestContext): Promise<Record<string, string>> {
    // The framework hands the token out in the readable XSRF-TOKEN cookie; a
    // GET primes it and an unsafe call echoes it back as a header.
    await request.get('/help');
    const cookie = (await request.storageState()).cookies.find((c) => c.name === 'XSRF-TOKEN');
    if (!cookie) {
      throw new Error('XSRF-TOKEN cookie not set');
    }

    return { 'X-CSRF-Token': decodeURIComponent(cookie.value) };
  },

  async drainQueue(): Promise<void> {
    // The worker stops on the first round that finds the queue empty; no
    // clock is involved. messenger:consume has no such option, so a test-only
    // script runs the framework WorkerFactory with stopWhenIdle.
    runScript('drain-queue.php');
  },

  async drainFaultQueue(): Promise<void> {
    // The fault server's own database; the worker's mail lands in the same
    // var/mail outbox the fault server reads.
    runScriptOn(FAULT_DATABASE_URL, 'drain-queue.php');
  },

  async runScheduledTask(command: RecurringCommandName): Promise<void> {
    runScript('run-recurring.php', `Middag\\Demo\\Helpdesk\\Schedule\\${command}`);
  },

  async scheduledDeclarations(): Promise<string[]> {
    // debug:scheduler lists the recurring messages of the scheduler_default
    // schedule the composition registers.
    const out = runConsole('debug:scheduler');

    return [...out.matchAll(/\\Schedule\\(\w+Command)\b/g)].map((m) => m[1]);
  },

  // Every spec runs here; the one this target lacks is the second plugin.
  excludedSpecs: {
    'auth/two-plugins.spec.ts': 'no-second-plugin',
  },

  webServers: [
    { command: serve('demo.sqlite', PORT), url: `http://localhost:${PORT}` },
    {
      // Second server: DEMO_FAULT_MODE=1 on its own database. The variables
      // reach the PHP process environment; DemoEnv reads them even when
      // variables_order leaves $_ENV empty.
      command: serve('fault.sqlite', FAULT_PORT),
      url: `http://localhost:${FAULT_PORT}/login`,
      env: {
        DATABASE_URL: FAULT_DATABASE_URL,
        DEMO_FAULT_MODE: '1',
        MAIL_CAPTURE: '1',
        MAINTENANCE_FLAG: `${SHELL}/var/fault-maintenance.flag`,
      },
    },
  ],
};
