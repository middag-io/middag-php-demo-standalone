# E2E tests (Playwright)

Full-stack end-to-end tests for the MIDDAG help-desk demo: real PHP + Inertia +
the built React bundle, driven in a browser. Playwright seeds a fresh SQLite
database, boots `composer serve`, and exercises auth, navigation, and the core
ticket business flows on **desktop and mobile** viewports.

## Targets

The same app runs on three targets (DEMO-001), and the suite runs against one
of them per run, picked by `E2E_TARGET` (default `standalone`). An unknown name
fails before any test runs. `standalone`, `moodle` and `wordpress` are filled
in; the host targets run against a site that is already serving the built
plugin (the CI jobs build it).

```bash
E2E_TARGET=standalone npx playwright test core/   # the core suite
E2E_TARGET=standalone npx playwright test         # core + extended
# A WordPress site built by .github/scripts/wordpress-e2e-site.sh and served at WORDPRESS_URL:
E2E_TARGET=wordpress WORDPRESS_URL=http://127.0.0.1:8000 WORDPRESS_DIR=/path/to/wordpress \
  npx playwright test core/ --project=core
# A Moodle site with the plugin and the fixture plugin installed, served at MOODLE_URL (core + extended):
E2E_TARGET=moodle MOODLE_URL=http://127.0.0.1:8000 MOODLE_DIR=/path/to/moodle npx playwright test
```

### The target contract

`targets/contract.ts` declares what a spec may ask of a host (DEMO-004);
`targets/<target>.ts` fills it in:

| Member | Standalone | Moodle | WordPress |
|---|---|---|---|
| `baseURL`, `routePrefix`, `url()`, `path()` | `http://localhost:$E2E_PORT` (default 8080), no prefix | `$MOODLE_URL`, every route under the plugin's entry script `/local/middaghelpdesk/index.php` | `$WORDPRESS_URL`; `url()` puts a domain path in the `route` argument of the plugin's admin page (`/wp-admin/admin.php?page=middag-helpdesk&route=%2Ftickets`, the form of WordPress's canonical admin URL), and `/help` on the front route `/middag-helpdesk/help`; `path()` reads it back |
| `loginPath`, `submitLogin()`, `login()` | `/login`, the shell's own form | `/login/index.php`, by email | `/wp-login.php`, by email |
| `logout()` | the account menu of the app header | the logout link of Moodle's user menu | the logout link of the admin bar |
| `users` | `demo@middag.io` (supervisor), `agent@middag.io` (agent), password `DEMO_USER_PASSWORD` | the same emails, created by `shells/moodle/cli/seed.php` | `demo@example.com` (supervisor), `agent@example.com` (agent), created by `shells/wordpress/dev/seed-users.php`, password `DEMO_USER_PASSWORD` |
| `writeHeaders()` | `X-CSRF-Token` from the `XSRF-TOKEN` cookie | `X-CSRF-Token` from the `XSRF-TOKEN` cookie (the sesskey) | `X-CSRF-Token` from the page's `csrfToken` prop (WordPress sets no `XSRF-TOKEN` cookie) |
| `drainQueue()` | `targets/standalone/drain-queue.php`: the framework `WorkerFactory` over `async` with `stopWhenIdle`, so it returns when the queue is empty (test-only; `messenger:consume` has no idle stop) | `admin/cli/adhoc_task.php --execute` | `wp action-scheduler run --group=middag-helpdesk` |
| `runScheduledTask()` | `targets/standalone/run-recurring.php <command class>`: dispatches the `#[RecurringCommand]` now, since the scheduler transport fires on the clock (test-only, never in an artifact) | `admin/cli/scheduled_task.php --execute=<task>` | `wp middag-helpdesk recurring run <command>`, the adapter's operator command |
| `scheduledDeclarations()` | the classes `bin/console debug:scheduler` lists | the tasks `admin/cli/scheduled_task.php --list` lists | `targets/wordpress/recurring-hooks.php`: the hook the adapter projects each command on, and whether Action Scheduler or WP-Cron has it scheduled |
| `webServers` | the main server and the fault-mode server, each on a fresh seeded SQLite database | none: the site is already serving | none: the site is already serving |
| `secondPlugin` | none | the fixture plugin `local_helpdeskfixture` (`tests/Shells/Moodle/fixtures/`), installed beside the help desk | none |
| `excludedSpecs` | `auth/two-plugins.spec.ts` | `fault/*`, `navigation/coverage.spec.ts` | `fault/*`, `navigation/coverage.spec.ts`, `auth/two-plugins.spec.ts` |

Specs build URLs with `route(target, path)`, read a URL back with `pathOf(target, url)`
(or `expectPath()` and `isPath()` of `helpers/route.ts`), sign in through
`target.login()` and never name a host or a host path.

### The core suite

`core/` holds one test per scenario, the same on every target: open a ticket,
comment, close through a danger Confirmation, permission denied, CSRF (403
`csrf_token_mismatch`), queue processed, scheduled task, flash list,
validation (422 `validation_failed` plus the Inertia field error), a host
account with no help-desk capability denied (403 on `/tickets`), login
required (a guest is sent to the login of the host), and the table state in the
URL (a sorted second page survives a reload, a new page and history, under the
block key `tickets[...]`, and the host's own parameters survive with it). It signs in
per test and runs serially, because the triggers drain shared host state.

### The differences catalog

`targets/differences.ts` lists every way a target, or a viewport, departs
from the others in something a spec can see: id, targets, scenario, reason. A
`test.skip`, `test.fixme` or `.skip(` must cite an id of the catalog on the same
line (`differs(target.id, '<id>')` tells whether an entry applies to the target);
`npm run check:skips` (`scripts/check-skips.mjs`, run in CI) fails otherwise.

The rest of the folders are the extended suite. It runs on every target; a
spec a target cannot run by design (the fault server, the standalone coverage
page, a second plugin) is listed in the target's `excludedSpecs` with the id of
its catalog entry. `playwright.config.ts` ignores those specs, prints them with
their reason at the start of the run, and fails on an id that is not a catalog
entry of the target.

## Layout

```
e2e/
├── auth/
│   ├── login.spec.ts      # valid login, invalid credentials, protected-route redirect
│   └── logout.spec.ts     # logout via the account menu + session teardown
├── navigation/
│   └── navigation.spec.ts # dashboard, tickets list, ticket detail, agents
├── business/
│   ├── agents.spec.ts     # CrudBuilder agents index: cells, sort, row link, side-panel edit
│   └── critical-flow.spec.ts # required-field validation (i18n contract) + edit a ticket
├── core/                  # the core suite: one spec per scenario, every target
├── targets/               # the target contract, the three targets, differences.ts
├── scripts/check-skips.mjs # every skip cites a catalog id (CI)
├── helpers/
│   └── route.ts           # domain-path assertions, the app mount, the initial page
├── fixtures/              # generated storage state (.auth/, gitignored)
├── auth.setup.ts          # logs in once, saves storage state for the authed projects
└── playwright.config.ts
```

**Projects:** `setup` (logs in → storage state) → `desktop` + `mobile` (authenticated
navigation/business specs, reusing the storage state) and `auth-flows` (login/logout,
which run without storage state because they test authentication itself).

## Prerequisites

- PHP 8.4 with `pdo_sqlite`, and Composer dependencies installed in the repo root
  (`composer install`).
- Node 22+.
- The React bundle built into `public/build` (gitignored). Build it once:

  ```bash
  cd ../ui && npm ci && npm run build:host
  ```

- Install the E2E dependencies + browser:

  ```bash
  npm ci
  npx playwright install chromium
  ```

The seeded logins are `demo@middag.io` (the supervisor, used by the stored
session) and `agent@middag.io` (no `helpdesk:supervise`, used by the capability
spec), with the password `DEMO_USER_PASSWORD`. See `users` of the target.

## Run locally

The `webServer` config boots the app automatically. Locally it **reuses** an
already-running `composer serve` on `:8080`; otherwise it seeds a fresh DB
(`composer install:db`) and starts the server itself.

```bash
npm test            # headless, all projects (desktop + mobile + auth flows)
npm run test:ui     # Playwright UI mode (watch + time-travel)
npm run test:headed # headed browser
npm run report      # open the last HTML report (with the traces of failed tests)
npm run codegen     # record selectors against http://localhost:8080
```

When no `DEMO_USER_PASSWORD` is set, each run generates a random password and
seeds the users with it. A reused server keeps the users of the first run, so
fix the password for local runs that reuse one:

```bash
export DEMO_USER_PASSWORD=$(openssl rand -hex 12)   # once per shell, before the server starts
```

Target a subset:

```bash
npx playwright test --project=desktop
npx playwright test auth/
npx playwright test -g "validation"
```

## Reports & debugging

- **HTML report** after a run: `npm run report` (`playwright-report/`).
- On failure: a **screenshot**, a **video** and a **trace** are kept — open the trace from the report or with `npx playwright show-trace <trace.zip>`.
- No retries, locally or in CI: a scenario that passes only on a second try is a defect to find, not a pass.

## CI

The `e2e` job of `.github/workflows/ci.yml` runs the suite on push and on every
pull request, on PHP 8.3 to 8.6: it installs PHP + Composer, builds the React
bundle, installs Chromium, then runs `npm test` (CI starts a freshly seeded
server, no reuse). The HTML report is uploaded as an artifact. The job is part
of the `CI required` check, so a red E2E blocks the merge.

The `e2e-highest` job of the same workflow runs on `main` and on demand, never
on a pull request: it reruns the desktop projects against the highest PHP
dependencies and the latest `@middag-io/react`, and opens or updates an issue on
failure instead of failing the run.

## Selector conventions

Resilient, accessibility-first selectors only — `getByRole`, `getByLabel`,
`getByText` on contract-driven titles/labels. No CSS-class or DOM-structure
coupling (the `@middag-io/react` markup can change). Label regexes are anchored
(`/^password/i`) so a "Show password" toggle does not collide with the field.

## Coverage — suggested extensions

The current suite covers the critical happy/error paths. To deepen coverage:

1. **Complete the create wizard end-to-end** — the new-ticket form is a two-step
   wizard whose Customer field is an async entity-picker. Drive it: fill Subject →
   open the Customer combobox → pick a seeded customer → **Continue** → confirm on
   the Schedule step → assert the new ticket lands in the queue. (Today we cover the
   wizard's *validation* path; the full create path is the main gap.)
2. **In-app menu navigation** — click the sidebar nav links (not just `goto`),
   opening the mobile sidebar (`Toggle Sidebar`) first on the mobile project.
3. **More business flows** — ticket status transitions, adding a comment, agent
   assignment, and the SLA-escalation surface.
4. **The invalid-credentials toast** — assert the transient "Invalid credentials"
   flash (needs catching it before it auto-dismisses, e.g. via an `expect.poll` or
   intercepting the flash prop).
5. **Accessibility** — fold in `@axe-core/playwright` for per-page a11y assertions.
6. **Visual regression** — `toHaveScreenshot()` baselines for key pages.
7. **API-level checks** — assert the `/api/tickets/dto` 422 envelope shape directly
   (the structured `{message,key,domain,params}` i18n contract) alongside the UI test.
