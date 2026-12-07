// SPDX-License-Identifier: Apache-2.0
// SPDX-FileCopyrightText: 2026 MIDDAG

import { test, expect } from '@playwright/test';
import { route, target } from '../targets';

/**
 * Fault server only: /_test/crash throws, and the kernel answers with the 500
 * error page drawn by the demo's ErrorPageRenderer. The main server has no such
 * route (a PHPUnit test proves its 404). A target without a fault server
 * lists this spec in its excludedSpecs.
 */
test('a crash renders the 500 error page', async ({ page }) => {
  await target.login(page, target.users.supervisor);

  const response = await page.goto(route(target, '/_test/crash'));
  expect(response?.status()).toBe(500);
  await expect(page.getByTestId('error-page-title')).toContainText('500');
});
