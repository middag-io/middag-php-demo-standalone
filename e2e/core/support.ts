// SPDX-License-Identifier: Apache-2.0
// SPDX-FileCopyrightText: 2026 MIDDAG

import { expect, type APIRequestContext, type Page } from '@playwright/test';
import { route, target } from '../targets';

/**
 * Helpers of the core suite. Everything host-specific goes through the target
 * contract, so the same specs run on every target.
 */
export interface NewTicket {
  subject: string;
  priority?: 'low' | 'normal' | 'high' | 'urgent';
  dueAt?: string;
}

/** Creates a ticket through the JSON API of the signed-in context; returns its id. */
export async function createTicket(request: APIRequestContext, ticket: NewTicket): Promise<number> {
  const response = await request.post(route(target, '/api/tickets'), {
    headers: { Accept: 'application/json', ...(await target.writeHeaders(request)) },
    form: {
      subject: ticket.subject,
      customer_id: '1',
      priority: ticket.priority ?? 'normal',
      channel: 'web',
      ...(ticket.dueAt ? { due_at: ticket.dueAt } : {}),
    },
  });
  expect(response.status()).toBe(201);

  return (await response.json()).id as number;
}

/** Opens the Activity tab of a ticket detail. */
export async function openActivity(page: Page, id: number): Promise<void> {
  await page.goto(route(target, `/tickets/${id}`));
  await page.getByRole('tab', { name: /^activity/i }).click();
}

/** A subject unique to this run. */
export function uniqueSubject(label: string): string {
  return `${label} ${Date.now()}-${Math.floor(Math.random() * 1e6)}`;
}
