// SPDX-License-Identifier: Apache-2.0
// SPDX-FileCopyrightText: 2026 MIDDAG

import { test, expect } from '@playwright/test';
import { route, target } from '../targets';

/**
 * The coverage catalogue, a page of the standalone shell only (the host
 * targets list this spec in their excludedSpecs): it renders without a
 * contract or block error, as route-sweep.spec.ts checks for the domain pages.
 */
const RENDER_FAILURES = /Invalid page contract\.|Unknown block type:|Unknown layout template:|Unknown shell:|Unknown field component/;

test('renders /coverage without a contract or block error', async ({ page }) => {
  const pageErrors: string[] = [];
  page.on('pageerror', (error) => pageErrors.push(error.message));

  const response = await page.goto(route(target, '/coverage'));
  expect(response?.status()).toBe(200);
  await page.waitForLoadState('networkidle');

  await expect(page.getByRole('alert').filter({ hasText: RENDER_FAILURES })).toHaveCount(0);
  expect(pageErrors).toEqual([]);
});
