// SPDX-License-Identifier: Apache-2.0
// SPDX-FileCopyrightText: 2026 MIDDAG

import { test, expect } from '@playwright/test';
import { route, target } from '../targets';

/**
 * The ticket queue in server mode: the free DenseTableBlock sends page, per_page,
 * sort, direction, search and filter[...] as query parameters, and the server
 * answers with one filtered, sorted page. The tag search uses seeded tags that
 * no other spec edits: billing is on three tickets.
 *
 * This spec drives the server through the URL the table reads. That each
 * control keeps the rest of the query when clicked is proved in
 * ticket-queue.spec.ts.
 */
test('filters and pages the ticket queue on the server', async ({ page, isMobile }) => {
  await page.goto(route(target, '/tickets?search=billing&sort=subject&direction=asc&per_page=2'));
  await expect(page.getByText('Invoice PDF export is blank').first()).toBeVisible();
  await expect(page.getByText('Refund processed for duplicate charge').first()).toBeVisible();
  await expect(page.getByText('Update billing address')).toHaveCount(0);
  await expect(page.getByText('Cannot log in after password reset')).toHaveCount(0);

  await page.goto(route(target, '/tickets?search=billing&sort=subject&direction=asc&per_page=2&page=2'));
  await expect(page.getByText('Update billing address').first()).toBeVisible();
  await expect(page.getByText('Invoice PDF export is blank')).toHaveCount(0);
  await expect(page.getByText('Refund processed for duplicate charge')).toHaveCount(0);

  await page.goto(route(target, '/tickets?search=billing&filter[status]=new'));
  await expect(page.getByText('Invoice PDF export is blank').first()).toBeVisible();
  await expect(page.getByText('Update billing address')).toHaveCount(0);

  // The desktop table has the pager; the mobile card list leaves it out. The
  // seeded queue holds more than one default page of ten.
  if (!isMobile) {
    await page.goto(route(target, '/tickets'));
    await expect(page.getByText(/^1 \/ \d+$/)).toBeVisible();
    await page.getByRole('button', { name: 'Next page' }).click();
    await expect(page).toHaveURL(/[?&]page=2(&|$)/);
    await expect(page.getByText(/^2 \/ \d+$/)).toBeVisible();
  }
});
