// SPDX-License-Identifier: Apache-2.0
// SPDX-FileCopyrightText: 2026 MIDDAG

import { test, expect } from '@playwright/test';
import { existsSync, rmSync, writeFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { route, target } from '../targets';

/**
 * The second server (DEMO_FAULT_MODE=1, its own database): an isolated module,
 * the maintenance gate and database isolation from the main server. A target
 * without a fault server lists this spec in its excludedSpecs (fault-server).
 */
const FLAG = fileURLToPath(new URL('../../shells/standalone/var/fault-maintenance.flag', import.meta.url));
const MAIN = `http://localhost:${process.env.E2E_PORT ?? 8080}`;

test.afterEach(() => {
  if (existsSync(FLAG)) rmSync(FLAG);
});

test('the maintenance flag closes the application and reopens it', async ({ page }) => {
  writeFileSync(FLAG, '');
  const closed = await page.goto(route(target, '/help'));
  expect(closed?.status()).toBe(503);
  await expect(page.getByTestId('maintenance-title')).toBeVisible();

  rmSync(FLAG);
  const open = await page.goto(route(target, '/help'));
  expect(open?.status()).toBe(200);
});

test('a change on the fault server does not reach the main database', async ({ page, request }) => {
  const subject = `Fault-only subject ${Date.now()}`;
  await target.login(page, target.users.supervisor);
  await page.goto(route(target, '/tickets/3/edit'));
  await page.getByLabel(/^subject/i).fill(subject);
  await page.getByRole('button', { name: /save|update|apply/i }).first().click();
  await expect(page.getByText(subject).first()).toBeVisible();

  const main = await request.get(`${MAIN}${route(target, '/help')}`);
  expect(main.status()).toBe(200);
  const mainDetail = await request.get(`${MAIN}${route(target, '/tickets/3')}`, { maxRedirects: 0 });
  expect(await mainDetail.text()).not.toContain(subject);
});
