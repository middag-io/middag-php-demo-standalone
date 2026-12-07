// SPDX-License-Identifier: Apache-2.0
// SPDX-FileCopyrightText: 2026 MIDDAG

import { test, expect } from '@playwright/test';
import { route, target } from '../targets';

test('core 11: login required, a guest is sent to the login of the host and reads nothing', async ({ page }) => {
  // No sign-in: the browser carries no session of the host.
  await page.goto(route(target, '/tickets'));
  await expect(page).toHaveURL((url) => url.pathname === target.loginPath);
  await expect(page.getByText('Cannot log in after password reset')).toHaveCount(0);

  const json = await page.request.get(route(target, '/api/entities/customers'), { headers: { Accept: 'application/json' }, maxRedirects: 0 });
  expect([302, 303, 401, 403]).toContain(json.status());
  expect(await json.text()).not.toContain('Maria Silva');
});
