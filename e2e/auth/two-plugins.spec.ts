// SPDX-License-Identifier: Apache-2.0
// SPDX-FileCopyrightText: 2026 MIDDAG

import { test, expect, type APIRequestContext } from '@playwright/test';
import { route, target } from '../targets';
import { createTicket, uniqueSubject } from '../core/support';
import { initialPage } from '../helpers/route';

/**
 * Two framework-based plugins on one site and one browser session: the help
 * desk and the target's second plugin (on Moodle, the fixture plugin of
 * tests/Shells/Moodle/fixtures). Each refuses a POST without the CSRF token;
 * with the site's token each POST passes, and the session value and the flash
 * the second plugin wrote survive the help desk's POST: neither plugin reads,
 * clears or overwrites the other's session. A target without a second plugin
 * lists this spec in its excludedSpecs (no-second-plugin).
 */
const NOTE_SAVED = 'Note saved.';

interface Note {
  component: string;
  note: string | null;
  flash: string[];
}

async function readNote(request: APIRequestContext, prefix: string): Promise<Note> {
  const response = await request.get(`${prefix}/note`, { headers: { Accept: 'application/json' } });
  expect(response.status()).toBe(200);

  return (await response.json()) as Note;
}

test('session, CSRF and flash of each plugin survive a POST of the other', async ({ page }) => {
  const second = target.secondPlugin;
  if (!second) {
    throw new Error(`${target.id} serves no second plugin: list this spec in its excludedSpecs.`);
  }
  const note = uniqueSubject('Kept by the second plugin');

  await target.login(page, target.users.supervisor);
  const id = await createTicket(page.request, { subject: uniqueSubject('Two plugins') });
  const headers = await target.writeHeaders(page.request);

  // Without the token both plugins refuse the POST.
  for (const url of [`${second.routePrefix}/note`, route(target, `/tickets/${id}/comments`)]) {
    const refused = await page.request.post(url, { headers: { Accept: 'application/json' }, form: { note, body: note }, maxRedirects: 0 });
    expect(refused.status(), url).toBe(403);
    expect((await refused.json()).error, url).toBe('csrf_token_mismatch');
  }

  // The second plugin keeps a value in its session and flashes a message.
  const saved = await page.request.post(`${second.routePrefix}/note`, { headers, form: { note }, maxRedirects: 0 });
  expect(saved.status()).toBe(303);

  // The help desk takes a POST with the same token and flashes its own message.
  const comment = await page.request.post(route(target, `/tickets/${id}/comments`), {
    headers,
    form: { body: uniqueSubject('A comment between two plugins') },
    maxRedirects: 0,
  });
  expect(comment.status()).toBe(303);

  // The second plugin's value and flash are still there; reading the flash clears it.
  expect(await readNote(page.request, second.routePrefix)).toEqual({ component: expect.any(String), note, flash: [NOTE_SAVED] });
  expect(await readNote(page.request, second.routePrefix)).toEqual({ component: expect.any(String), note, flash: [] });

  // The help desk renders its own flash, and not the second plugin's.
  await page.goto(comment.headers()['location']);
  const flash = (await initialPage(page)).props?.flash ?? {};
  expect(flash.success ?? []).toContain('Comment added.');
  expect(JSON.stringify(flash)).not.toContain(NOTE_SAVED);
});
