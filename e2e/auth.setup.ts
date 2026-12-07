// SPDX-License-Identifier: Apache-2.0
// SPDX-FileCopyrightText: 2026 MIDDAG

import { test as setup } from '@playwright/test';
import { target } from './targets';

const authFile = 'fixtures/.auth/user.json';

/**
 * Signs the supervisor in once through the login of the target and persists
 * the storage state, reused by the desktop, mobile and api projects so the
 * navigation, business and api specs start signed in.
 */
setup('authenticate', async ({ page }) => {
  await target.login(page, target.users.supervisor);
  await page.context().storageState({ path: authFile });
});
