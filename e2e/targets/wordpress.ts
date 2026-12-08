// SPDX-License-Identifier: Apache-2.0
// SPDX-FileCopyrightText: 2026 MIDDAG

import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';
import { expect, type APIRequestContext, type Page } from '@playwright/test';
import type { Credentials, E2ETarget, RecurringCommandName } from './contract';

/**
 * The WordPress target: the help desk installed as the middag-helpdesk plugin
 * on a WordPress site that is already serving (the CI job installs it with
 * Action Scheduler, seeds it and starts PHP's built-in server; WORDPRESS_URL
 * is its home URL). The pages of the domain are served in wp-admin by the
 * plugin's admin page, which carries the domain path in its `route` argument;
 * the help page is the plugin's front route under /middag-helpdesk. Login is
 * wp-login.php, by email. The queue is Action Scheduler, run by WP-CLI
 * (`wp action-scheduler run`), and a recurring command is fired by the
 * adapter's operator command (`wp middag-helpdesk recurring run`).
 * WORDPRESS_PHP runs WP-CLI (default `wp`), with WORDPRESS_DIR as the site.
 */
const ROOT = fileURLToPath(new URL('../../', import.meta.url));
const URL_ = process.env.WORDPRESS_URL ?? 'http://127.0.0.1:8000';
const WORDPRESS_DIR = process.env.WORDPRESS_DIR ?? '';
const COMMAND = (process.env.WORDPRESS_PHP ?? 'wp').split(' ').filter((part) => part !== '');
const COMPONENT = 'middag-helpdesk';

/** The front routes of the plugin: domain path => site path. */
const FRONT: Readonly<Record<string, string>> = { '/help': `/${COMPONENT}/help` };

const password = (): string => process.env.DEMO_USER_PASSWORD ?? '';

/** Runs WP-CLI against the site under test. */
function wp(...args: string[]): string {
  if (WORDPRESS_DIR === '') {
    throw new Error('Set WORDPRESS_DIR to the root of the WordPress site under test.');
  }
  const [binary, ...prefix] = COMMAND;

  return execFileSync(binary, [...prefix, `--path=${WORDPRESS_DIR}`, ...args], {
    cwd: ROOT,
    env: process.env,
    encoding: 'utf8',
    timeout: 120_000,
  });
}

/** The URL of a domain path: the front route, or the plugin's admin page with the path in `route`. */
function url(path: string): string {
  const [pathname, query] = path.split('?', 2);
  if (FRONT[pathname]) {
    return `${FRONT[pathname]}${query ? `?${query}` : ''}`;
  }

  return `/wp-admin/admin.php?page=${COMPONENT}&route=${encodeURIComponent(pathname)}${query ? `&${query}` : ''}`;
}

/** The domain path of a URL of the site: the front route's domain path, or the `route` argument of the admin page. */
function path(parsed: URL): string {
  const front = Object.entries(FRONT).find(([, site]) => site === parsed.pathname);
  if (front) {
    return front[0];
  }

  return parsed.searchParams.get('route') ?? parsed.pathname;
}

export const wordpress: E2ETarget = {
  id: 'wordpress',
  baseURL: URL_,
  routePrefix: `/wp-admin/admin.php?page=${COMPONENT}&route=`,
  url,
  path,
  hostQuery: { page: COMPONENT },
  loginPath: '/wp-login.php',
  users: {
    get supervisor(): Credentials {
      return { email: 'demo@example.com', password: password(), name: 'Supervisor' };
    },
    get agent(): Credentials {
      return { email: 'agent@example.com', password: password(), name: 'Agent' };
    },
    get plain(): Credentials {
      return { email: 'plain@example.com', password: password(), name: 'Plain' };
    },
  },

  async submitLogin(page: Page, user: Credentials): Promise<void> {
    await page.goto('/wp-login.php');
    await page.locator('#user_login').fill(user.email);
    await page.locator('#user_pass').fill(user.password);
    await page.locator('#wp-submit').click();
  },

  async login(page: Page, user: Credentials): Promise<void> {
    await this.submitLogin(page, user);
    await expect(page).not.toHaveURL(/\/wp-login\.php/);
  },

  async logout(page: Page): Promise<void> {
    // The admin bar's logout link carries the nonce wp-login.php checks.
    await page.goto('/wp-admin/');
    const href = await page.locator('#wp-admin-bar-logout a').getAttribute('href');
    if (!href) {
      throw new Error('No logout link in the WordPress admin bar');
    }
    await page.goto(href);
    await expect(page).toHaveURL(/\/wp-login\.php/);
  },

  async writeHeaders(request: APIRequestContext): Promise<Record<string, string>> {
    // The nonce of the plugin's page action (middag-helpdesk:middag) reaches
    // the ui as the page's csrfToken prop (WP-004); the first visit of a page
    // carries the page as JSON.
    const html = await (await request.get(url('/'))).text();
    const json = /<script type="application\/json" data-page="[^"]+">([\s\S]*?)<\/script>/.exec(html)?.[1];
    const token = json ? (JSON.parse(json.replace(/<\\\//g, '</')) as { props?: { csrfToken?: string } }).props?.csrfToken : undefined;
    if (!token) {
      throw new Error('No csrfToken on the help-desk page');
    }

    return { 'X-CSRF-Token': token };
  },

  async drainQueue(): Promise<void> {
    // Runs every due action of the plugin's group, its queued messages among
    // them, and returns when none is left.
    wp('action-scheduler', 'run', `--group=${COMPONENT}`, '--batches=0');
  },

  async runScheduledTask(command: RecurringCommandName): Promise<void> {
    wp(COMPONENT, 'recurring', 'run', command);
  },

  async scheduledDeclarations(): Promise<string[]> {
    const out = wp('eval-file', '--use-include', `${ROOT}e2e/targets/wordpress/recurring-hooks.php`);
    const report = JSON.parse(out.trim().split('\n').pop() ?? '{}') as Record<string, { scheduled: boolean }>;

    return Object.entries(report)
      .filter(([, entry]) => entry.scheduled)
      .map(([command]) => command as RecurringCommandName);
  },

  // The site is already serving (installed, seeded and started by the job):
  // Playwright starts nothing.
  webServers: [],

  excludedSpecs: {
    'fault/fault.spec.ts': 'fault-server',
    'fault/mail-outbox.spec.ts': 'fault-server',
    'fault/server-error.spec.ts': 'fault-server',
    'navigation/coverage.spec.ts': 'coverage-catalogue',
    'auth/two-plugins.spec.ts': 'no-second-plugin',
  },
};
