// SPDX-License-Identifier: Apache-2.0
// SPDX-FileCopyrightText: 2026 MIDDAG

import { test, expect } from '@playwright/test';
import { target } from '../targets';
import { createTicket, openActivity, uniqueSubject } from './support';

test('core 6: queue processed, an urgent ticket gets its internal escalation comment after the queue trigger', async ({ page }) => {
  await target.login(page, target.users.supervisor);
  const id = await createTicket(page.request, { subject: uniqueSubject('Core urgent'), priority: 'urgent' });

  // Enqueued, not handled: the request itself writes no escalation.
  await openActivity(page, id);
  await expect(page.getByText(/SLA escalation:/)).toHaveCount(0);

  await target.drainQueue();

  await openActivity(page, id);
  await expect(page.getByText(/SLA escalation: urgent-priority ticket/).first()).toBeVisible();
});
