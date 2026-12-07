// SPDX-License-Identifier: Apache-2.0
// SPDX-FileCopyrightText: 2026 MIDDAG

import { test, expect } from '@playwright/test';
import { differs, route, target } from '../targets';

/**
 * The JSON API with the authenticated storage state: the two validation styles,
 * CSRF, the route middleware request id and the CORS allowlist. No browser.
 */
test.describe('ticket API', () => {
  test('creates a ticket through the rules() request (201)', async ({ request }) => {
    const response = await request.post(route(target, '/api/tickets'), {
      headers: { Accept: 'application/json', ...(await target.writeHeaders(request)) },
      form: { subject: 'API created ticket', customer_id: '1', priority: 'normal', channel: 'web' },
    });
    expect(response.status()).toBe(201);
    const body = await response.json();
    expect(typeof body.id).toBe('number');
    expect(body.ref).toHaveLength(12);
  });

  test('rejects an invalid ticket through the typed DTO (422)', async ({ request }) => {
    const response = await request.post(route(target, '/api/tickets/dto'), {
      headers: { Accept: 'application/json', ...(await target.writeHeaders(request)) },
      form: { priority: 'high' },
    });
    expect(response.status()).toBe(422);
    expect((await response.json()).error).toBe('validation_failed');
  });

  test('refuses a write without the CSRF token', async ({ request }) => {
    const response = await request.post(route(target, '/api/tickets'), {
      headers: { Accept: 'application/json' },
      form: { subject: 'No token', customer_id: '1' },
    });
    expect(response.status()).toBe(403);
    expect((await response.json()).error).toBe('csrf_token_mismatch');
  });

  test('stamps a request id', async ({ request }) => {
    const response = await request.get(route(target, '/api/entities/customers'), { headers: { Accept: 'application/json' } });
    expect(response.status()).toBe(200);
    expect(response.headers()['x-request-id']).toMatch(/^[0-9a-f-]{36}$/);
  });

  test('answers CORS for the allowed origin only', async ({ request }) => {
    test.skip(differs(target.id, 'cors-option'), '[cors-option] the CORS allowlist is an option of the standalone composition');

    const allowed = await request.get(route(target, '/api/entities/customers'), {
      headers: { Accept: 'application/json', Origin: 'http://localhost:5173' },
    });
    expect(allowed.headers()['access-control-allow-origin']).toBe('http://localhost:5173');

    const other = await request.get(route(target, '/api/entities/customers'), {
      headers: { Accept: 'application/json', Origin: 'https://elsewhere.example' },
    });
    expect(other.headers()['access-control-allow-origin']).toBeUndefined();
  });
});
