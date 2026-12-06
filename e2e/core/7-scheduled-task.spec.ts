// SPDX-License-Identifier: Apache-2.0
// SPDX-FileCopyrightText: 2026 MIDDAG

import { test, expect } from '@playwright/test';
import { target } from '../targets';
import { createTicket, openActivity, uniqueSubject } from './support';

test('core 7: scheduled task, the SLA sweep escalates a breached ticket after the target trigger and both recurring commands are registered', async ({ page }) => {
  // The host has both recurring commands of the domain registered.
  expect(await target.scheduledDeclarations()).toEqual(expect.arrayContaining(['SweepSlaCommand', 'RemindStaleTicketsCommand']));

  await target.login(page, target.users.supervisor);
  // A high-priority ticket already past its due time.
  const id = await createTicket(page.request, { subject: uniqueSubject('Core breached'), priority: 'high', dueAt: '2020-01-01 00:00' });

  await openActivity(page, id);
  await expect(page.getByText(/SLA breach:/)).toHaveCount(0);

  // The sweep enqueues the breach escalation; the queue trigger handles it.
  await target.runScheduledTask('SweepSlaCommand');
  await target.drainQueue();

  await openActivity(page, id);
  await expect(page.getByText(/SLA breach: high-priority ticket/).first()).toBeVisible();
});
