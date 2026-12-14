// SPDX-License-Identifier: Apache-2.0
// SPDX-FileCopyrightText: 2026 MIDDAG

/**
 * The differences catalog (DEMO-004): every way a target, or a viewport of a
 * target, departs from the others in something a spec can see. A spec that
 * skips or narrows a check names the id of its entry (see
 * scripts/check-skips.mjs, which CI runs), and a target that does not run a
 * whole spec lists it in its excludedSpecs with the id of its entry, so no
 * exclusion exists outside this table.
 */
export interface Difference {
  /** Stable id a spec cites in its skip reason. */
  readonly id: string;
  /** The targets it applies to ('*' for every target). */
  readonly targets: readonly string[] | '*';
  /** The scenario or spec it affects. */
  readonly scenario: string;
  /** Why the target differs. */
  readonly reason: string;
}

export const DIFFERENCES: readonly Difference[] = [
  {
    id: 'base-url-and-prefix',
    targets: '*',
    scenario: 'every scenario',
    reason: 'Each host serves the app at its own origin and route prefix; specs build URLs through route().',
  },
  {
    id: 'host-login',
    targets: '*',
    scenario: 'every scenario that signs in',
    reason: 'Each host signs in through its own screen (standalone /login); specs sign in through target.login().',
  },
  {
    id: 'denied-page-body',
    targets: '*',
    scenario: 'core: permission denied',
    reason: 'The body of the 403 page is the host page; the status and the hidden surface are the same, so the spec asserts only those.',
  },
  {
    id: 'queue-trigger',
    targets: '*',
    scenario: 'core: queue processed',
    reason: 'Each host drains its queue with its own runner (standalone: a test-only script that runs the worker until the queue is idle); specs call target.drainQueue().',
  },
  {
    id: 'scheduled-trigger',
    targets: '*',
    scenario: 'core: scheduled task',
    reason: 'Each host fires a recurring command with its own runner (standalone: a test-only script that dispatches the command; the scheduler transport fires on the clock); specs call target.runScheduledTask().',
  },
  {
    id: 'mobile-no-column-headers',
    targets: '*',
    scenario: 'extended: agents table and ticket queue sorting',
    reason: 'The phone layout renders the table as a card list without column headers, so header sorting has nothing to click.',
  },
  {
    id: 'mobile-shared-wizard-session',
    targets: '*',
    scenario: 'extended: create wizard',
    reason: 'The desktop and mobile projects share one signed-in session and the wizard keeps its partial in it, so one viewport runs it.',
  },
  {
    id: 'mobile-collapsed-breadcrumb',
    targets: '*',
    scenario: 'extended: breadcrumb',
    reason: 'The shell collapses the breadcrumb trail on small screens.',
  },
  {
    id: 'mobile-input-font',
    targets: '*',
    scenario: 'extended: the look of the form controls',
    reason: 'The ui gives text inputs a 16px font on small screens, so a phone does not zoom in when one takes the focus; the 14px check holds on desktop.',
  },
  {
    id: 'fault-server',
    targets: ['moodle', 'wordpress'],
    scenario: 'extended: fault/ (maintenance flag, isolated database, mail outbox, crash route)',
    reason: 'The fault server is a second standalone server (DEMO_FAULT_MODE=1) on its own database, with mail capture and a maintenance flag file; a host serves one site and has no such mode.',
  },
  {
    id: 'coverage-catalogue',
    targets: ['moodle', 'wordpress'],
    scenario: 'extended: the coverage page',
    reason: 'The coverage catalogue (/coverage) is a page of the standalone shell; the host plugins do not serve it.',
  },
  {
    id: 'cors-option',
    targets: ['moodle', 'wordpress'],
    scenario: 'extended: ticket API, CORS allowlist',
    reason: 'The global CORS allowlist is an option of the standalone composition (StandaloneApp::create); a host plugin leaves cross-origin requests to its host.',
  },
  {
    id: 'host-error-page',
    targets: ['moodle', 'wordpress'],
    scenario: 'extended: not-found page',
    reason: 'The body of the 404 page is the host page; the status is the same, so the spec asserts the body and its way back only where the demo draws the page.',
  },
  {
    id: 'no-second-plugin',
    targets: ['standalone', 'wordpress'],
    scenario: 'extended: two plugins on one site',
    reason: 'The probe needs a second framework-based plugin served on the same site and session, and one site token that both accept: the standalone app is one application, and on WordPress each plugin checks the nonce of its own page action, so tests/Shells/WordPress/TwoPluginsOneSiteTest proves the fixture plugin beside the help desk over HTTP with the nonce of each plugin instead.',
  },
];

/** The ids of the catalog, for the skip check. */
export const DIFFERENCE_IDS: ReadonlySet<string> = new Set(DIFFERENCES.map((d) => d.id));

/** Whether the catalog entry `id` applies to the target `targetId`; an unknown id throws. */
export function differs(targetId: string, id: string): boolean {
  const entry = DIFFERENCES.find((d) => d.id === id);
  if (!entry) {
    throw new Error(`Unknown differences catalog id "${id}".`);
  }

  return entry.targets === '*' || entry.targets.includes(targetId);
}
