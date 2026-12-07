// SPDX-License-Identifier: Apache-2.0
// SPDX-FileCopyrightText: 2026 MIDDAG

import { test, expect } from '@playwright/test';
import { route, target } from '../targets';

test.describe('logout', () => {
  test('logs out and protected routes bounce back to login', async ({ page }) => {
    const user = target.users.supervisor;
    await target.login(page, user);
    await page.goto(route(target, '/tickets'));
    await expect(page).not.toHaveURL((url) => url.pathname === target.loginPath);

    // The logout the host offers (standalone: the account menu of the app header).
    await target.logout(page, user);

    // Session cleared: a protected route now bounces back to the login.
    await page.goto(route(target, '/tickets'));
    await expect(page).toHaveURL((url) => url.pathname === target.loginPath);
  });
});
