// SPDX-License-Identifier: Apache-2.0
// SPDX-FileCopyrightText: 2026 MIDDAG

import { test, expect } from '@playwright/test';
import { route, target } from '../targets';
import { expectPath } from '../helpers/route';

test('the ticket breadcrumb leads back to the list', async ({ page, isMobile }) => {
  test.skip(isMobile, '[mobile-collapsed-breadcrumb] the shell collapses the breadcrumb trail on small screens');
  await page.goto(route(target, '/tickets/2'));
  const trail = page.getByRole('navigation', { name: /breadcrumb/i });
  await expect(trail).toContainText('#2');
  await trail.getByRole('link', { name: 'Tickets' }).click();
  await expectPath(page, /^\/tickets$/);
});
