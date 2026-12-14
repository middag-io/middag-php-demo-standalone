// SPDX-License-Identifier: Apache-2.0
// SPDX-FileCopyrightText: 2026 MIDDAG

import { test, expect, type APIRequestContext } from '@playwright/test';
import { route, target } from '../targets';

/**
 * Fault server only (mail capture on): creating a ticket queues the "ticket
 * created" mail on the async transport, and the worker sends it with the
 * ticket summary attached; the request itself mails nothing, so a failing
 * mail transport cannot fail the ticket creation. The spec reads the captured
 * mail over HTTP from `/_test/outbox`, a route that exists only with
 * DEMO_FAULT_MODE=1, so it never reads the server's var/mail directory. A
 * target without a fault server lists this spec in its excludedSpecs.
 */
interface CapturedMail {
  subject: string;
  attachments: string[];
}

async function capturedMailFor(request: APIRequestContext, subject: string): Promise<CapturedMail | undefined> {
  const response = await request.get(route(target, '/_test/outbox'), { headers: { Accept: 'application/json' } });
  if (!response.ok()) {
    return undefined;
  }
  const { data } = (await response.json()) as { data: CapturedMail[] };
  return data.find((mail) => typeof mail.subject === 'string' && mail.subject.includes(subject));
}

test('a new ticket queues the mail, and the worker sends it with its attachment', async ({ page }) => {
  await target.login(page, target.users.supervisor);

  const subject = `Mail outbox ${Date.now()}`;
  const response = await page.request.post(route(target, '/api/tickets'), {
    headers: { Accept: 'application/json', ...(await target.writeHeaders(page.request)) },
    form: { subject, customer_id: '1', priority: 'normal', channel: 'web' },
  });
  expect(response.status()).toBe(201);
  const { id } = await response.json();
  expect(await capturedMailFor(page.request, subject), 'the request mails nothing').toBeUndefined();

  expect(target.drainFaultQueue, 'a target with a fault server drains its queue').toBeDefined();
  await target.drainFaultQueue!();

  await expect.poll(() => capturedMailFor(page.request, subject)).toBeDefined();
  expect((await capturedMailFor(page.request, subject))!.attachments).toContain(`ticket-${id}.txt`);
});
