import { test, expect } from '@playwright/test';
import { route, target } from '../targets';
import { createTicket, openActivity, uniqueSubject } from './support';

test('core 2: comment on a ticket and see the comment in the detail', async ({ page }) => {
  await target.login(page, target.users.supervisor);
  const id = await createTicket(page.request, { subject: uniqueSubject('Core comment') });
  const body = uniqueSubject('A comment from the core suite');

  const response = await page.request.post(route(target, `/tickets/${id}/comments`), {
    headers: await target.writeHeaders(page.request),
    form: { body },
  });
  expect(response.ok()).toBe(true);

  await openActivity(page, id);
  await expect(page.getByText(body).first()).toBeVisible();
});
