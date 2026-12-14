// SPDX-License-Identifier: Apache-2.0
// SPDX-FileCopyrightText: 2026 MIDDAG

import { test, expect, type Page } from "@playwright/test";
import { pathOf, route, target } from "../targets";
import { app } from "../helpers/route";

/**
 * The queue table keeps its state in the query string under its block key,
 * `tickets[...]` (UI-004), so a sorted second page survives a reload, a copy
 * of the URL in a new page, and back and forward; a search and a filter set
 * on page 2 go back to page 1. Every URL stays on the help desk's queue and
 * keeps the parameters the host reads itself (WordPress: `page=<slug>`). A
 * block key that is not a map (`?tickets=x`, `?agents=x`) answers 400.
 */
async function rows(page: Page): Promise<string[]> {
  const body = app(page).locator("tbody tr");
  await expect(body.first()).toBeVisible();

  return body.evaluateAll((trs) =>
    trs.map((tr) => (tr.querySelector("td")?.textContent ?? "").trim()),
  );
}

async function expectOnTheQueue(
  page: Page,
  state: Record<string, string>,
): Promise<void> {
  await expect.poll(() => pathOf(target, page.url())).toBe("/tickets");
  const params = new URL(page.url()).searchParams;
  for (const [name, value] of Object.entries(target.hostQuery ?? {})) {
    expect(params.get(name), `the host parameter ${name}`).toBe(value);
  }
  for (const [name, value] of Object.entries(state)) {
    expect(params.get(`tickets[${name}]`), `tickets[${name}]`).toBe(value);
  }
  expect(
    params.has("page") && !target.hostQuery?.page,
    "no top-level page of the table",
  ).toBe(false);
  await expect(
    page
      .getByRole("alert")
      .filter({ hasText: /Invalid page contract|Unknown block type/ }),
  ).toHaveCount(0);
}

test("core 12: table state, a sorted second page survives reload, a new page and history, and search and filter go back to page 1", async ({
  page,
  context,
}) => {
  await target.login(page, target.users.supervisor);
  await page.goto(route(target, "/tickets"));
  await expect(app(page).locator("tbody tr").first()).toBeVisible();

  // Sort by subject (ascending), then go to page 2.
  await app(page)
    .getByRole("button", { name: /^Subject/ })
    .click();
  await expect
    .poll(() => new URL(page.url()).searchParams.get("tickets[sort]"))
    .toBe("subject");
  const firstPage = await rows(page);
  await app(page).getByRole("button", { name: "Next page" }).click();
  await expect
    .poll(() => new URL(page.url()).searchParams.get("tickets[page]"))
    .toBe("2");
  await expectOnTheQueue(page, {
    sort: "subject",
    direction: "asc",
    page: "2",
  });
  const secondPage = await rows(page);
  expect(secondPage).not.toEqual(firstPage);
  // The server sorted by subject: page 1 then page 2 read in ascending order
  // under the collation of the target's database, which the test cannot name:
  // binary (SQLite), case-insensitive (MySQL), or a locale that also skips
  // punctuation (PostgreSQL). A page out of order fails all three.
  const bothPages = [...firstPage, ...secondPage];
  const collations: ((a: string, b: string) => number)[] = [
    (a, b) => (a < b ? -1 : a > b ? 1 : 0),
    new Intl.Collator("en", { sensitivity: "base" }).compare,
    new Intl.Collator("en", { sensitivity: "base", ignorePunctuation: true })
      .compare,
  ];
  const ascending = (cmp: (a: string, b: string) => number): boolean =>
    bothPages.every(
      (subject, i) => i === 0 || cmp(bothPages[i - 1], subject) <= 0,
    );
  expect(
    collations.some(ascending),
    `the subjects of pages 1 and 2 in order: ${bothPages.join(" | ")}`,
  ).toBe(true);

  // F5: the server reads the state back from the URL.
  await page.reload();
  await expectOnTheQueue(page, {
    sort: "subject",
    direction: "asc",
    page: "2",
  });
  expect(await rows(page)).toEqual(secondPage);

  // The same URL in a new page of the signed-in context.
  const copy = await context.newPage();
  await copy.goto(page.url());
  await expectOnTheQueue(copy, {
    sort: "subject",
    direction: "asc",
    page: "2",
  });
  expect(await rows(copy)).toEqual(secondPage);
  await copy.close();

  // Back to page 1 and forward to page 2 again.
  await page.goBack();
  await expect.poll(() => rows(page)).toEqual(firstPage);
  await expectOnTheQueue(page, { sort: "subject" });
  await page.goForward();
  await expect.poll(() => rows(page)).toEqual(secondPage);
  await expectOnTheQueue(page, { sort: "subject", page: "2" });

  // A search typed on page 2 goes back to page 1 and keeps the sort.
  await app(page).getByPlaceholder("Search subject or tag").fill("billing");
  await expect
    .poll(() => new URL(page.url()).searchParams.get("tickets[search]"))
    .toBe("billing");
  await expectOnTheQueue(page, {
    search: "billing",
    sort: "subject",
    page: "1",
  });
  await expect(
    app(page).getByText("Invoice PDF export is blank").first(),
  ).toBeVisible();

  // A filter set on top keeps the search and the sort.
  await app(page).getByRole("button", { name: "Filter", exact: true }).click();
  await page.getByRole("dialog").getByRole("combobox").first().click();
  await page.getByRole("option", { name: "Closed", exact: true }).click();
  await page.keyboard.press("Escape");
  await expect
    .poll(
      () =>
        new URL(page.url()).searchParams.get("tickets[filter][status]") ??
        new URL(page.url()).searchParams
          .getAll("tickets[filter][status][]")
          .join(","),
    )
    .toBe("closed");
  await expectOnTheQueue(page, {
    search: "billing",
    sort: "subject",
    page: "1",
  });
  await expect(
    app(page).getByText("Update billing address").first(),
  ).toBeVisible();
  await expect(app(page).getByText("Invoice PDF export is blank")).toHaveCount(
    0,
  );

  // A block key that is not a map is a malformed request, answered the same
  // way on every server-mode table: 400.
  for (const [path, key] of [
    ["/tickets", "tickets"],
    ["/agents", "agents"],
  ]) {
    const response = await page.request.get(
      route(target, `${path}?${key}=x`),
      { headers: { Accept: "application/json" } },
    );
    expect(response.status(), `${path}?${key}=x`).toBe(400);
    expect((await response.json()).success, `${path}?${key}=x`).toBe(false);
  }
});
