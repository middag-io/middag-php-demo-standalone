/**
 * The differences catalog (DEMO-004): every way a target, or a viewport of a
 * target, departs from the others in something a spec can see. A spec that
 * skips or narrows a check names the id of its entry (see
 * scripts/check-skips.mjs, which CI runs), so no exclusion exists outside this
 * table.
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
    id: 'capability-name',
    targets: '*',
    scenario: 'core: permission denied',
    reason: 'The host stores the supervise capability under its own name (target.superviseCapability).',
  },
  {
    id: 'queue-trigger',
    targets: '*',
    scenario: 'core: queue processed',
    reason: 'Each host drains its queue with its own runner (standalone: messenger:consume async); specs call target.drainQueue().',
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
];

/** The ids of the catalog, for the skip check. */
export const DIFFERENCE_IDS: ReadonlySet<string> = new Set(DIFFERENCES.map((d) => d.id));
