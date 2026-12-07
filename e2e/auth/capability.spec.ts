// SPDX-License-Identifier: Apache-2.0
// SPDX-FileCopyrightText: 2026 MIDDAG

import { test, expect, type Page } from '@playwright/test';
import { route, target } from '../targets';
import { initialPage } from '../helpers/route';

/**
 * The helpdesk:supervise gate, proved with the seeded agent login, which does
 * not hold the capability. The agents page hides the supervisor columns and the
 * "Edit" panel action, the agent detail hides the contact and activity table,
 * and the panel endpoints answer 403 to a direct call. The
 * supervisor reads the same endpoint, so the 403 comes from the capability and
 * not from the route. The phone run checks the card layout of the same page.
 */
const DENIED_NAME = 'Denied rename';

/** The roster rows of /agents as the server sent them (the page's initial JSON). */
async function rosterRows(page: Page): Promise<Record<string, unknown>[]> {
  await page.goto(route(target, '/agents'));
  const content = (await initialPage(page)).props?.contract?.layout?.regions?.content ?? [];
  const table = content.find((block: { key?: string }) => block.key === 'agents.table');

  return table?.data?.rows ?? [];
}

async function expectNoSupervisorSurface(page: Page): Promise<void> {
  await page.goto(route(target, '/agents'));
  // The roster itself is open to every agent.
  await expect(page.getByText('Ana Souza').first()).toBeVisible();
  await expect(page.getByRole('button', { name: 'Edit' })).toHaveCount(0);
  await expect(page.getByText('Open load', { exact: true })).toHaveCount(0);
  await expect(page.getByText('Availability', { exact: true })).toHaveCount(0);

  // The rows themselves carry no supervisor-only field, not only the columns.
  const rows = await rosterRows(page);
  expect(rows.length).toBeGreaterThan(0);
  for (const row of rows) {
    expect(Object.keys(row).sort()).toEqual(['active', 'id', 'name', 'role']);
  }

  // The agent detail is open too, without the supervisor contact and activity table.
  await page.goto(route(target, '/agents/1'));
  await expect(page.getByText('ana@middag.io')).toBeVisible();
  await expect(page.getByText('7-day intake', { exact: true })).toHaveCount(0);
  await expect(page.locator('a[href^="mailto:"]')).toHaveCount(0);
}

async function expectPanelDenied(page: Page): Promise<void> {
  const read = await page.request.get(route(target, '/agents/1/panel'), { headers: { Accept: 'application/json' } });
  expect(read.status()).toBe(403);

  const save = await page.request.post(route(target, '/agents/1/panel'), {
    headers: { Accept: 'application/json', ...(await target.writeHeaders(page.request)) },
    form: { name: DENIED_NAME, role: 'agent', active: '1' },
  });
  expect(save.status()).toBe(403);
}

test.describe('supervisor capability', () => {
  test('an agent without helpdesk:supervise gets no supervisor surface', async ({ page }) => {
    await target.login(page, target.users.agent);

    await expectNoSupervisorSurface(page);
    await expectPanelDenied(page);

    await page.goto(route(target, '/agents'));
    await expect(page.getByText(DENIED_NAME)).toHaveCount(0);
  });

  test('the supervisor reads the panel the agent is denied', async ({ page }) => {
    await target.login(page, target.users.supervisor);

    const read = await page.request.get(route(target, '/agents/1/panel'), { headers: { Accept: 'application/json' } });
    expect(read.status()).toBe(200);
    expect((await read.json()).submitLabel).toBe('Save agent');

    const rows = await rosterRows(page);
    expect(rows.length).toBeGreaterThan(0);
    expect(rows[0]).toHaveProperty('availability');
    expect(rows[0]).toHaveProperty('workload');
  });
});

test.describe('supervisor capability on a phone', () => {
  test.use({ viewport: { width: 412, height: 839 }, isMobile: true, hasTouch: true });

  test('an agent without helpdesk:supervise gets no supervisor surface', async ({ page }) => {
    await target.login(page, target.users.agent);

    await expectNoSupervisorSurface(page);
    await expectPanelDenied(page);
  });
});
