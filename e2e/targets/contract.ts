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
  /** Path of the login screen of the host. */
  readonly loginPath: string;
  /** The seeded logins: a supervisor (access + supervise) and an agent (access only). */
  readonly users: { readonly supervisor: Credentials; readonly agent: Credentials };
  /** The host name of the supervise capability, as the host stores it. */
  readonly superviseCapability: string;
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

/** A route of the domain under the prefix of the target. */
export function route(target: E2ETarget, path: string): string {
  return `${target.routePrefix}${path}`;
}
