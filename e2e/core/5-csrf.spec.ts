import { test, expect } from '@playwright/test';
import { route, target } from '../targets';

test('core 5: CSRF, a POST without the token answers 403 with csrf_token_mismatch', async ({ page }) => {
  await target.login(page, target.users.supervisor);

  const response = await page.request.post(route(target, '/api/tickets'), {
    headers: { Accept: 'application/json' },
    form: { subject: 'No token', customer_id: '1', priority: 'normal', channel: 'web' },
  });
  expect(response.status()).toBe(403);
  expect((await response.json()).error).toBe('csrf_token_mismatch');
});
