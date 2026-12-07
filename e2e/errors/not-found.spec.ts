// SPDX-License-Identifier: Apache-2.0
// SPDX-FileCopyrightText: 2026 MIDDAG

import { test, expect } from '@playwright/test';
import { differs, route, target } from '../targets';
import { expectPath } from '../helpers/route';

test('an unknown route answers 404', async ({ page }) => {
  await target.login(page, target.users.supervisor);
  const response = await page.goto(route(target, '/no-such-page'));
  expect(response?.status()).toBe(404);
});

test('an unknown route renders the 404 error page with a way back to the dashboard', async ({ page }) => {
  test.skip(differs(target.id, 'host-error-page'), '[host-error-page] the host draws the 404 page');
  await target.login(page, target.users.supervisor);

  const response = await page.goto(route(target, '/no-such-page'));
  expect(response?.status()).toBe(404);
  await expect(page.getByTestId('error-page-title')).toContainText('404');
  await page.getByRole('link', { name: /back to the dashboard/i }).click();
  await expectPath(page, /^\/$/);
});
