// SPDX-License-Identifier: Apache-2.0
// SPDX-FileCopyrightText: 2026 MIDDAG

import { test, expect } from '@playwright/test';
import { route, target } from '../targets';
import { app, expectPath } from '../helpers/route';

/**
 * Authenticated (storageState from the setup project). Navigation is driven by
 * direct visits + per-page render assertions on the contract-driven page titles
 * and subtitles — resilient across the desktop and mobile projects (the mobile
 * sidebar collapses the menu links, so in-app menu clicks are a separate,
 * documented coverage extension rather than baked into every viewport here).
 */
test.describe('primary navigation', () => {
  test('dashboard renders at the root', async ({ page }) => {
    await page.goto(route(target, '/'));
    await expectPath(page, /^\/$/);
    await expect(page.getByText('Help-desk dashboard')).toBeVisible();
  });

  test('the app stylesheet applies inside the host page', async ({ page }) => {
    await page.goto(route(target, '/'));
    await expect(page.getByText('Help-desk dashboard')).toBeVisible();
    // A utility class of the ui takes effect: the stylesheet of the entry is
    // linked by the shell and reaches the mount element.
    const flex = app(page).locator('[class~="flex"]').first();
    await expect(flex).toHaveCSS('display', 'flex');
  });

  test('tickets list renders', async ({ page }) => {
    // Sorted by subject, so the seeded rows stay on the first page whatever
    // other specs added to the queue before.
    await page.goto(route(target, '/tickets?tickets[sort]=subject&tickets[direction]=asc'));
    await expectPath(page, /^\/tickets$/);
    await expect(page.getByRole('link', { name: /new ticket/i })).toBeVisible();
    // A seeded ticket subject proves the queue rendered its rows — and survives
    // the responsive switch from a desktop table to mobile cards (no columnheaders).
    await expect(
      page.getByText(/Cannot log in|API returns 500|Awaiting customer/i).first(),
    ).toBeVisible();
  });

  test('opens a ticket detail', async ({ page }) => {
    await page.goto(route(target, '/tickets/1'));
    await expectPath(page, /^\/tickets\/1$/);
    await expect(page.getByText(/Ticket detail/i)).toBeVisible();
  });

  test('agents page renders', async ({ page }) => {
    await page.goto(route(target, '/agents'));
    await expectPath(page, /^\/agents$/);
    // A seeded agent name proves the page rendered its data (not just the shell).
    await expect(page.getByText(/Ana Souza|Bruno Lima|Carla Dias|Diego Melo/).first()).toBeVisible();
  });
});
