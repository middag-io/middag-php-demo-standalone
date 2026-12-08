// SPDX-License-Identifier: Apache-2.0
// SPDX-FileCopyrightText: 2026 MIDDAG

import { test, expect } from '@playwright/test';
import { route, target } from '../targets';
import { expectPath } from '../helpers/route';

test('core 9: validation, the JSON API answers 422 validation_failed with the field error and the Inertia form shows it without a reload', async ({ page }) => {
  await target.login(page, target.users.supervisor);

  const response = await page.request.post(route(target, '/api/tickets/dto'), {
    headers: { Accept: 'application/json', ...(await target.writeHeaders(page.request)) },
    form: { priority: 'high' },
  });
  expect(response.status()).toBe(422);
  const envelope = await response.json();
  expect(envelope.error).toBe('validation_failed');
  expect(JSON.stringify(envelope.errors ?? envelope)).toContain('subject');

  await page.goto(route(target, '/tickets/new'));
  // A marker on window survives an Inertia visit and dies with a full reload.
  await page.evaluate(() => ((window as unknown as { coreMarker: number }).coreMarker = 1));
  await page.getByRole('button', { name: /continue|next/i }).first().click();

  await expect(page.getByText(/should not be blank|must not be blank|is required/i).first()).toBeVisible();
  await expectPath(page, /^\/tickets\/new$/);
  expect(await page.evaluate(() => (window as unknown as { coreMarker?: number }).coreMarker)).toBe(1);
});
