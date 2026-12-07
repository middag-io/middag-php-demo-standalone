// SPDX-License-Identifier: Apache-2.0
// SPDX-FileCopyrightText: 2026 MIDDAG

import { test, expect } from '@playwright/test';
import { route, target } from '../targets';

test('core 10: plain account denied, a host account with no help-desk capability gets 403 on /tickets', async ({ page }) => {
  // Signed in to the host, with no capability of the help desk. The login
  // itself succeeds; where the host lands after it (on standalone, the
  // dashboard, which refuses this account) is not the subject here.
  await target.submitLogin(page, target.users.plain);
  await page.waitForLoadState('networkidle');

  const response = await page.goto(route(target, '/tickets'));
  expect(response?.status()).toBe(403);
  await expect(page.getByText('Cannot log in after password reset')).toHaveCount(0);

  const json = await page.request.get(route(target, '/api/entities/customers'), { headers: { Accept: 'application/json' } });
  expect(json.status()).toBe(403);
});
