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
  /** Path of the login screen of the host. */
  readonly loginPath: string;
  /** The seeded logins: a supervisor (access + supervise) and an agent (access only). */
  readonly users: { readonly supervisor: Credentials; readonly agent: Credentials };
  /** Signs the page in as the user through the login screen of the host. */
  login(page: Page, user: Credentials): Promise<void>;
  /** The headers an unsafe call of a signed-in context sends to pass the CSRF check of the host. */
  writeHeaders(request: APIRequestContext): Promise<Record<string, string>>;
  /** Runs the queue of the host until the messages enqueued so far are handled. */
  drainQueue(): Promise<void>;
  /** Fires one recurring command now, the way the host fires it, without waiting for the clock. */
  runScheduledTask(command: RecurringCommandName): Promise<void>;
  /** The recurring commands the host has registered, by short class name. */
  scheduledDeclarations(): Promise<string[]>;
  /** The servers Playwright starts (or reuses) before the run, with a fresh, seeded database. */
  readonly webServers: readonly WebServer[];
}

/** A route of the domain: under the prefix of the target, or as the target spells it. */
export function route(target: E2ETarget, path: string): string {
  return target.url ? target.url(path) : `${target.routePrefix}${path}`;
}
