// SPDX-License-Identifier: Apache-2.0
// SPDX-FileCopyrightText: 2026 MIDDAG

import { expect, type Page } from '@playwright/test';
import { pathOf, target } from '../targets';

/**
 * Waits until the page is on a domain path that matches the pattern, however
 * the target spells the URL around it (a prefix, an entry script, a query
 * argument). The pattern reads the domain path only: '/tickets', '/' for the
 * dashboard.
 */
export async function expectPath(page: Page, pattern: RegExp): Promise<void> {
  await expect.poll(() => pathOf(target, page.url())).toMatch(pattern);
}

/** Whether a request URL is the domain path `path` on the target. */
export function isPath(url: string, path: string): boolean {
  return pathOf(target, url) === path;
}

/** The initial Inertia page the server sent with the HTML document, read from its JSON script. */
export async function initialPage(page: Page): Promise<{ props?: Record<string, any> }> {
  const json = await page.locator('script[type="application/json"][data-page]').textContent();

  return JSON.parse(json ?? '{}');
}

/** The mount element of the app, so a locator never reaches the host page around it. */
export function app(page: Page) {
  return page.locator('[data-middag-helpdesk-app]');
}
