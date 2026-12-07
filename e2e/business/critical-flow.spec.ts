// SPDX-License-Identifier: Apache-2.0
// SPDX-FileCopyrightText: 2026 MIDDAG

import { test, expect } from '@playwright/test';
import { pathOf, route, target } from '../targets';
import { expectPath } from '../helpers/route';

/**
 * Authenticated (storageState). Core help-desk business states: the error path
 * (required-field validation, which dogfoods the framework v0.11.0 i18n error
 * contract in the browser) and a success path (editing a seeded ticket through
 * the prefilled form_panel, which PUTs and redirects).
 */
test.describe('ticket lifecycle', () => {
  test('surfaces a validation message when a required field is empty (i18n contract)', async ({ page }) => {
    await page.goto(route(target, '/tickets/new'));

    // Advance the create wizard with an empty Subject -> required-field validation.
    await page.getByRole('button', { name: /continue|next|próximo|avançar/i }).first().click();

    // v0.11.0 resolves each error to a human {message} (EN by default).
    await expect(
      page.getByText(/should not be blank|must not be blank|is required|obrigat/i).first(),
    ).toBeVisible();
    await expectPath(page, /^\/tickets\/new$/);
  });

  test('edits a seeded ticket and persists the change', async ({ page }) => {
    const subject = `E2E edited ${Date.now()}`;

    // Ticket #3 is open and assigned. The seeded #1 is urgent and unassigned, so
    // the renderer blocks its save client-side on
    // the assignee required_when rule.
    await page.goto(route(target, '/tickets/3/edit'));
    await expect(page.getByText(/Edit ticket #3/i)).toBeVisible();

    const subjectField = page.getByLabel(/^subject/i);
    await subjectField.fill(subject);
    await page.getByRole('button', { name: /save|update|salvar|atualizar|apply/i }).first().click();

    // The PUT redirects off the edit screen to the queue, where other specs'
    // tickets can push #3 off the first page; the Subject field of the detail
    // shows the new value (the phone layout hides the page title).
    await expect.poll(() => pathOf(target, page.url())).not.toMatch(/\/edit$/);
    await page.goto(route(target, '/tickets/3'));
    await expect(page.getByRole('definition').filter({ hasText: subject })).toBeVisible();
  });
});
