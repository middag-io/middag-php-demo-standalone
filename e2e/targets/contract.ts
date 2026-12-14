// SPDX-License-Identifier: Apache-2.0
// SPDX-FileCopyrightText: 2026 MIDDAG

import type { APIRequestContext, Page } from '@playwright/test';

/**
 * The E2E target contract (DEMO-004): everything the core suite needs to know
 * about one host. A spec never names a host; it asks the target for the base
 * URL, the route prefix, the login, the seeded users and the two triggers. A
 * target that differs from the others in a way a spec can see records it in
 * the differences catalog (differences.ts), never with a bare skip.
 */
export interface Credentials {
  readonly email: string;
  readonly password: string;
  /** The display name the host shows for the signed-in user (the account menu). */
  readonly name: string;
}

/** A recurring command of the domain, by its short class name. */
export type RecurringCommandName = 'SweepSlaCommand' | 'RemindStaleTicketsCommand';

export interface WebServer {
  readonly command: string;
  readonly url: string;
  readonly env?: Record<string, string>;
}

export interface E2ETarget {
  /** The E2E_TARGET value that selects it. */
  readonly id: string;
  /** Origin the browser and the request fixture talk to. */
  readonly baseURL: string;
  /** Origin of the fault-mode server of the extended fault/ specs, when the target has one. */
  readonly faultURL?: string;
  /** Path prefix of every help-desk route under the base URL ('' when mounted at the root). */
  readonly routePrefix: string;
  /**
   * The URL of a domain path (with its query) on a host where a prefix is not
   * enough to spell it, such as an admin page that carries the path in a query
   * argument. route() uses it when the target has one.
   */
  url?(path: string): string;
  /**
   * The domain path of a URL of the target, the inverse of route(), on a host
   * where stripping the prefix is not enough. pathOf() uses it when the target has one.
   */
  path?(url: URL): string;
  /**
   * Query parameters the host itself reads on every page of the app and that
   * must survive every navigation of the app (WordPress: the admin screen's
   * `page`). Absent when the host reads none.
   */
  readonly hostQuery?: Readonly<Record<string, string>>;
  /** Path of the login screen of the host. */
  readonly loginPath: string;
  /**
   * The seeded logins: a supervisor (access + supervise), an agent (access
   * only) and a plain account of the host with no help-desk capability.
   */
  readonly users: { readonly supervisor: Credentials; readonly agent: Credentials; readonly plain: Credentials };
  /** Fills the login screen of the host with the credentials and submits it, whatever the outcome. */
  submitLogin(page: Page, user: Credentials): Promise<void>;
  /** Signs the page in as the user through the login screen of the host. */
  login(page: Page, user: Credentials): Promise<void>;
  /** Signs the signed-in user out the way the host offers it, and waits until the logout is done. */
  logout(page: Page, user: Credentials): Promise<void>;
  /** The headers an unsafe call of a signed-in context sends to pass the CSRF check of the host. */
  writeHeaders(request: APIRequestContext): Promise<Record<string, string>>;
  /** Runs the queue of the host until the messages enqueued so far are handled. */
  drainQueue(): Promise<void>;
  /** The same for the fault server, on a target that has one (faultURL). */
  drainFaultQueue?(): Promise<void>;
  /** Fires one recurring command now, the way the host fires it, without waiting for the clock. */
  runScheduledTask(command: RecurringCommandName): Promise<void>;
  /** The recurring commands the host has registered, by short class name. */
  scheduledDeclarations(): Promise<string[]>;
  /** The servers Playwright starts (or reuses) before the run, with a fresh, seeded database. */
  readonly webServers: readonly WebServer[];
  /**
   * A second framework-based plugin the host serves beside the help desk, on
   * the same site and session: its route prefix. Absent on a target without one.
   */
  readonly secondPlugin?: { readonly routePrefix: string };
  /**
   * The specs of the extended suite this target does not run, by path under
   * e2e/, each with the id of the differences catalog entry that says why.
   * playwright.config.ts ignores them and prints the list; an id that is not
   * in the catalog, or whose entry does not name the target, fails the run.
   */
  readonly excludedSpecs: Readonly<Record<string, string>>;
}

/** A route of the domain: under the prefix of the target, or as the target spells it. */
export function route(target: E2ETarget, path: string): string {
  return target.url ? target.url(path) : `${target.routePrefix}${path}`;
}

/** The domain path of a URL (absolute, or relative to the base URL) of the target: '/tickets', '/' for the dashboard. */
export function pathOf(target: E2ETarget, url: string | URL): string {
  const parsed = typeof url === 'string' ? new URL(url, target.baseURL) : url;
  if (target.path) {
    return target.path(parsed);
  }
  const { pathname } = parsed;
  if (target.routePrefix !== '' && pathname.startsWith(target.routePrefix)) {
    return pathname.slice(target.routePrefix.length) || '/';
  }

  return pathname;
}
