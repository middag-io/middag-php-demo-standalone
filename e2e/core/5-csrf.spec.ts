// SPDX-License-Identifier: Apache-2.0
// SPDX-FileCopyrightText: 2026 MIDDAG

import { test, expect } from '@playwright/test';
import { route, target } from '../targets';
import { createTicket, uniqueSubject } from './support';

test('core 5: CSRF, a POST without the token answers 403 with csrf_token_mismatch on an API and a page route and creates nothing', async ({ page }) => {
  await target.login(page, target.users.supervisor);
  const subject = uniqueSubject('No token');

  const response = await page.request.post(route(target, '/api/tickets'), {
    headers: { Accept: 'application/json' },
    form: { subject, customer_id: '1', priority: 'normal', channel: 'web' },
  });
  expect(response.status()).toBe(403);
  expect((await response.json()).error).toBe('csrf_token_mismatch');

  // A page route (the form post of the queue) refuses it the same way.
  const pageRoute = await page.request.post(route(target, '/tickets'), {
    headers: { Accept: 'application/json' },
    form: { subject, customer_id: '1', priority: 'normal', channel: 'web' },
    maxRedirects: 0,
  });
  expect(pageRoute.status()).toBe(403);
  expect((await pageRoute.json()).error).toBe('csrf_token_mismatch');

  // The same subject posted with the token: the queue search then lists it
  // once, so the refused POST wrote nothing.
  await createTicket(page.request, { subject });
  await page.goto(route(target, `/tickets?tickets[search]=${encodeURIComponent(subject)}`));
  await expect(page.getByText(subject, { exact: true })).toHaveCount(1);
});
