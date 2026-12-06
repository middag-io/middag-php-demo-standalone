// SPDX-License-Identifier: Apache-2.0
// SPDX-FileCopyrightText: 2026 MIDDAG

import { test, expect } from '@playwright/test';
import { route, target } from '../targets';
import { uniqueSubject } from './support';

test('core 8: flash list, two success messages of one action are both shown', async ({ page }) => {
  await target.login(page, target.users.supervisor);

  // Creating a high-priority ticket flashes "Ticket created." and the queued
  // escalation, both at the success level.
  const response = await page.request.post(route(target, '/tickets'), {
    headers: await target.writeHeaders(page.request),
    form: { subject: uniqueSubject('Core flash'), customer_id: '1', priority: 'high', channel: 'web' },
    maxRedirects: 0,
  });
  expect(response.status()).toBe(303);

  // The browser follows the redirect and renders the flash of the session.
  await page.goto(response.headers()['location']);
  await expect(page.getByText('Ticket created.').first()).toBeVisible();
  await expect(page.getByText('SLA escalation queued for a supervisor.').first()).toBeVisible();
});
