// SPDX-License-Identifier: Apache-2.0
// SPDX-FileCopyrightText: 2026 MIDDAG

import { test, expect } from '@playwright/test';
import { route, target } from '../targets';

/** The login of the host, driven through the target: success, refusal and the redirect of a guest. */
test.describe('authentication', () => {
  test('logs in with valid credentials and lands authenticated', async ({ page }) => {
    await target.login(page, target.users.supervisor);

    // A guarded page answers instead of sending the browser to the login.
    await page.goto(route(target, '/tickets'));
    await expect(page).not.toHaveURL((url) => url.pathname === target.loginPath);
  });

  test('rejects invalid credentials and stays on the login screen', async ({ page }) => {
    await target.submitLogin(page, { ...target.users.supervisor, password: 'wrong-password' });
    // Invalid credentials bring the login screen back (the message is the
    // host's); the durable proof is that the form is still on screen, i.e. no
    // session was established.
    await expect(page).toHaveURL((url) => url.pathname === target.loginPath);
    await expect(page.locator('input[type="password"]')).toBeVisible();
  });

  test('redirects an unauthenticated visitor from a protected route to login', async ({ page }) => {
    await page.goto(route(target, '/tickets'));
    await expect(page).toHaveURL((url) => url.pathname === target.loginPath);
  });
});
