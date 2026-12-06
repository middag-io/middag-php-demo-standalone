# CLAUDE.md — middag-io/demo-standalone

> A **durable** orientation guide for the agent: what this repo is, its boundaries,
> and how to work in it. **Not a file index** (it rots on every move) — use Glob/Grep
> to locate symbols. The codebase is the source of truth; live structure comes from
> `domain/` and `shells/standalone/`, not from here.

## What this is (30s)

The **standalone proof harness** for the MIDDAG OSS stack. A real, runnable
**help-desk** application that boots `middag-io/framework` + `middag-io/ui` with **no
host (Moodle/WordPress) and no proprietary `middag-io/core`**. Each `@api` symbol of the
framework and ui is mapped in [`COVERAGE.md`](COVERAGE.md): covered by a demo test or E2E
spec, proved by the host adapters, or a gap with its reason. `ApiCoverageTest` fails the
moment the installed framework or ui drifts from that map.

Example application: not a library, no public API, do not require it as a dependency.
It is `composer type: "project"`; the supported libraries are documented in the hub
(https://docs.middag.dev/libraries/).

## The one rule: behaviour belongs upstream

The demo **uses** the OSS packages; it does not reimplement them. A bug in the kernel,
bus, forms, validation, or contracts is a `middag-io/framework` / `middag-io/ui` issue —
fix it there. If you hit an upstream gap, **record it** in the coverage map
(`coverage/api.php`, rendered into `COVERAGE.md`) rather than working around it
silently here. And never import a host API or the proprietary core: that boundary is the whole point of the harness.

## How it's wired

- **Layout (DEMO-001, DEMO-002):** the help-desk domain lives in `domain/`
  (`Middag\Demo\Helpdesk\`), host-free: it imports only `middag-io/framework`,
  `middag-io/ui`, Symfony components and PSR. The standalone shell lives in
  `shells/standalone/` (`Middag\Demo\Helpdesk\Shell\Standalone\` → `src/`); its class
  list is the closed table of DEMO-002, which `tests/Architecture/ShellClassesDeclaredTest`
  reads. `tests/Architecture/DomainIsHostFreeTest` refuses Moodle, WordPress, their
  adapters and the shell in `domain/`.
- **Composition root:** `shells/standalone/app.php` holds the one
  `StandaloneApp::create()` call of the framework with its options;
  `public/index.php`, `bin/console` and the tests require it.
  `shells/standalone/config/services.php` holds the explicit definitions. The domain
  module (`domain/HelpdeskModule.php`) and the shell module
  (`HelpdeskStandaloneModule`) are the closed module list; discovery runs once over
  the shell's `src/` and the module directory.
- **Two validation styles, kept side by side** (this is intentional, do not collapse):
  the `rules()`-array `AbstractFormRequest` (`domain/Http/Request/CreateTicketRequest.php`,
  `POST /api/tickets`) **and** the typed DTO bound by Symfony's `#[MapRequestPayload]`
  (`domain/Http/Dto/TicketDto.php`, `POST /api/tickets/dto`).
- **Two persistence paradigms on one SQLite engine:** Active Record (`domain/Persistence/Model/`,
  on `HelpdeskModel`, which owns its Model slot) and Data Mapper (`domain/Entity/`,
  `domain/Persistence/Mapper/`, `domain/Persistence/Repository/`); `/parity` shows them together.
- **Messenger:** handlers declare `#[AsMessageHandler]`; `EscalateSlaCommand` goes to the
  durable Doctrine transport `async` (`#[AsMessage]`), drained by `messenger:consume`;
  the SLA sweep is a `#[RecurringCommand]`.
- **Tests** (`tests/`) build the **real** composition (`environment: test`) against
  in-memory SQLite — no mocks. `DemoTestCase` installs the schema, seeds the logins and
  signs the agent in by default; the framework test locator (`test.service_container`) reads private services.

## Conventions

- **Branch base:** `main`. **Commits:** Conventional Commits; **NEVER** `Co-Authored-By`;
  one lowercase scope (the `.githooks/commit-msg` hook enforces it — `composer install`
  wires `core.hooksPath`).
- **Release-trigger types:** release-please cuts a release only on `feat:`/`fix:`. A
  dependency bump meant to ship a release must be `fix(deps):` (`feat(deps):` passes only on
  `0.x`; from `2.0.0` it fails the version family check outside a window) —
  **never** `build(deps):`/`chore(deps):`, which release-please treats as non-user-facing and
  skips (the image then never publishes).
- **Version family (https://docs.middag.dev/libraries/reference/versioning-and-compatibility/):** only the MAJOR is shared across the
  `middag-php-*` family; MINOR and PATCH are per library. The maintainers open and close
  each repository's `2.N` window. A `feat:` needs an open `2.N` (or MAJOR) window; `!`,
  `BREAKING CHANGE:` and `Release-As:` are refused outside an open window. A waiting PR is
  kept current by merging `main` into it, never by rebase or force-push.
  Detail: [`CONTRIBUTING.md`](CONTRIBUTING.md#versioning). Do not change the
  release-please `versioning` or the sibling ranges before the cut.
- **PHP style:** `declare(strict_types=1)` in every file; PSR-12 + `@PhpCsFixer`; PSR-4
  `Middag\Demo\Helpdesk\` → `domain/`, `Middag\Demo\Helpdesk\Shell\Standalone\` →
  `shells/standalone/src/`. The Apache-2.0 header is applied by PHP-CS-Fixer.
- **Gates (green before delivery):** `composer check` (PHP-CS-Fixer + Rector dry-run +
  PHPStan L6) **&&** `composer test`. Auto-fix: `composer fix` / `composer fix:all`.
- **Docs language:** English (matches the rest of the OSS stack).

## Run

```bash
composer install        # also wires .githooks (commit-msg)
composer install:db     # SQLite schema + seed:demo   (login: demo@middag.io; password from DEMO_USER_PASSWORD, or generated and printed)
composer serve          # http://localhost:8080
composer test           # PHPUnit
composer check          # style + rector + phpstan L6
composer check:stan:ceiling  # phpstan at phpVersion 80600 (CI: PHP 8.6 job)
```

## Refs

- This repo's coverage matrix: [`COVERAGE.md`](COVERAGE.md).
- Framework architecture and ui contracts: https://docs.middag.dev/framework/.
