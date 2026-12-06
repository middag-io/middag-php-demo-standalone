// SPDX-License-Identifier: Apache-2.0
// SPDX-FileCopyrightText: 2026 MIDDAG

import { test, expect } from '@playwright/test';
import { route, target } from '../targets';
import { createTicket, uniqueSubject } from './support';

test('core 3: close a ticket through a danger Confirmation and see it closed', async ({ page }) => {
  await target.login(page, target.users.supervisor);
  const id = await createTicket(page.request, { subject: uniqueSubject('Core close') });

  await page.goto(route(target, `/tickets/${id}`));
  await page.getByRole('button', { name: /close ticket/i }).first().click();

  const dialog = page.getByTestId('confirm-dialog');
  await expect(dialog).toContainText('Close this ticket?');
  // The confirm button of a danger intent is the destructive variant.
  const confirm = dialog.getByTestId('confirm-dialog-confirm');
  await expect(confirm).toHaveAttribute('data-variant', 'destructive');
  await confirm.click();

  await expect(page.getByRole('button', { name: /close ticket/i })).toHaveCount(0);
  await expect(page.getByText(/Closed: Current/i).or(page.getByLabel(/Closed: Current/i)).first()).toBeAttached();
});
