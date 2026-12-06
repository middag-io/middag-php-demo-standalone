// SPDX-License-Identifier: Apache-2.0
// SPDX-FileCopyrightText: 2026 MIDDAG

import type { APIRequestContext } from '@playwright/test';

/**
 * The CSRF token the framework hands out in the readable XSRF-TOKEN cookie
 * (its CSRF listeners). A GET primes it; unsafe calls echo it back as a header.
 */
export async function csrfToken(request: APIRequestContext): Promise<string> {
  await request.get('/help');
  const state = await request.storageState();
  const cookie = state.cookies.find((c) => c.name === 'XSRF-TOKEN');
  if (!cookie) {
    throw new Error('XSRF-TOKEN cookie not set');
  }
  return decodeURIComponent(cookie.value);
}
