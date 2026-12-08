// SPDX-License-Identifier: Apache-2.0
// SPDX-FileCopyrightText: 2026 MIDDAG

import { test, expect } from '@playwright/test';
import { route, target } from '../targets';

test('core 4: permission denied, the agent sees no supervisor surface and a direct call answers 403', async ({ page }) => {
  // The agent holds access but not the supervise capability.
  await target.login(page, target.users.agent);

  await page.goto(route(target, '/agents'));
  await expect(page.getByText('Ana Souza').first()).toBeVisible();
  await expect(page.getByRole('button', { name: 'Edit' })).toHaveCount(0);

  const read = await page.request.get(route(target, '/agents/1/panel'), { headers: { Accept: 'application/json' } });
  expect(read.status()).toBe(403);
  expect((await read.json()).error).toBe('forbidden');

  // The parity page is a supervisor page too.
  const parity = await page.request.get(route(target, '/parity'), { headers: { Accept: 'application/json' } });
  expect(parity.status()).toBe(403);
  expect((await parity.json()).error).toBe('forbidden');

  const save = await page.request.post(route(target, '/agents/1/panel'), {
    headers: { Accept: 'application/json', ...(await target.writeHeaders(page.request)) },
    form: { name: 'Denied rename', role: 'agent', active: '1' },
  });
  expect(save.status()).toBe(403);
  expect((await save.json()).error).toBe('forbidden');

  // The record is unchanged: the agent detail still shows the seeded name.
  await page.goto(route(target, '/agents/1'));
  await expect(page.getByText('Ana Souza').first()).toBeVisible();
  await expect(page.getByText('Denied rename')).toHaveCount(0);
});
