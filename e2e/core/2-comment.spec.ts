// SPDX-License-Identifier: Apache-2.0
// SPDX-FileCopyrightText: 2026 MIDDAG

import { test, expect } from '@playwright/test';
import { target } from '../targets';
import { createTicket, openActivity, uniqueSubject } from './support';

test('core 2: comment on a ticket through the Activity form and see the comment in the detail', async ({ page }) => {
  await target.login(page, target.users.supervisor);
  const id = await createTicket(page.request, { subject: uniqueSubject('Core comment') });
  const body = uniqueSubject('A comment from the core suite');

  await openActivity(page, id);
  await page.getByLabel(/^comment/i).fill(body);
  await page.getByRole('button', { name: 'Add comment' }).click();
  await expect(page.getByText('Comment added.').first()).toBeVisible();

  await openActivity(page, id);
  await expect(page.getByText(body).first()).toBeVisible();
});
