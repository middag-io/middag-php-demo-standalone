// SPDX-License-Identifier: Apache-2.0
// SPDX-FileCopyrightText: 2026 MIDDAG

import { test, expect } from '@playwright/test';
import { route, target } from '../targets';
import { expectPath } from '../helpers/route';
import { uniqueSubject } from './support';

test('core 1: open a ticket through the Inertia form, see the success flash and the ticket in the queue', async ({ page }) => {
  await target.login(page, target.users.supervisor);
  const subject = uniqueSubject('Core open');

  await page.goto(route(target, '/tickets/new'));
  await page.getByLabel(/^subject/i).fill(subject);
  await page.getByLabel(/^description|^body/i).first().fill('Opened by the core suite.');
  // The entity picker searches the customers source after two characters.
  await page.getByRole('combobox', { name: /^customer/i }).fill('Maria');
  await page.getByRole('option', { name: /Maria Silva/ }).click();
  await page.getByRole('button', { name: /next|continue/i }).first().click();
  await expect(page).toHaveURL(/step=2/);
  await page.getByRole('button', { name: /create|confirm|finish|submit/i }).first().click();

  await expectPath(page, /^\/tickets$/);
  await expect(page.getByText('Ticket created.').first()).toBeVisible();
  await expect(page.getByText(subject).first()).toBeVisible();
});
