# middag-io/demo-standalone

[![License: Apache 2.0](https://img.shields.io/badge/License-Apache_2.0-blue.svg)](https://opensource.org/licenses/Apache-2.0)

A runnable help-desk application that boots **`middag-io/framework`** and **`middag-io/ui`**
with no proprietary code. One host-free app (`domain/`) runs on three targets
([DEMO-001](docs/decisions/DEMO-001-same-app-three-targets.md)): a PSR-15 web app rendered
by `@middag-io/react` and a console worker over SQLite (`shells/standalone`), a Moodle
plugin (`shells/moodle`) and a WordPress plugin (`shells/wordpress`).

Example application: not a library, no public API, do not require it as a dependency; see the [hub](https://docs.middag.dev/libraries/) for the supported libraries.

**No `@api` surface.** The demo is an application, not a package: nothing in it is
marked `@api`, and everything in `domain/` and `shells/` is internal. Classes, routes and the database
schema can change in any release without notice; build on `middag-io/framework` and
`middag-io/ui`, not on the demo.

Hub page, with what the demo shows and how to run it:
[docs.middag.dev — Demo Application](https://docs.middag.dev/framework/reference/demo-standalone/).

Every Symfony API this application uses, and the file that uses it:
[Works like Symfony](docs/works-like-symfony.md).

## Help and status

- **Status:** maintained with the framework and ui: each
  release builds against their current versions. [`COVERAGE.md`](COVERAGE.md) lists every
  `@api` symbol of the installed framework and ui as covered by a demo test or E2E spec,
  proved by the host adapters, or a gap with its reason. It is generated
  (`composer coverage:md`); CI regenerates it and fails on any difference, and
  `ApiCoverageTest` fails when the map and the installed libraries drift apart.
- **Questions and bugs:** https://github.com/middag-io/middag-php-demo-standalone/issues
- **Security reports:** follow [`SECURITY.md`](SECURITY.md); do not open a public issue.
- **Changes:** [`CHANGELOG.md`](CHANGELOG.md)

## Requirements

The PHP, Symfony and package ranges are the ones `composer.json` and `ui/package.json`
declare.

| Item | Requirement |
|---|---|
| PHP | `^8.3`: 8.3, 8.4, 8.5 and 8.6, with `pdo` and `pdo_sqlite`. `config.platform.php` is `8.3.0`, so `composer.lock` resolves at the floor |
| Symfony | `^7.4 \|\| ^8.1` for every Symfony component the demo requires. The lock resolves 7.4; a CI job without the platform pin proves 8.x |
| `middag-io/framework` | `^2.0.0-rc.23` |
| `middag-io/ui` | `^2.0.0-rc.9` |
| `@middag-io/react` (renderer, `ui/`) | `^0.59.0` |
| Host | the standalone target needs none. The Moodle plugin requires `middag-io/moodle` `^2.0.0-rc.21` ([`shells/moodle/README.md`](shells/moodle/README.md)); the WordPress plugin requires `middag-io/wordpress` `^2.0.0-rc.13` ([`shells/wordpress/README.md`](shells/wordpress/README.md)) |
| Database | SQLite, in a file or in memory |
| Docker image | PHP 8.4 (see [`DOCKER.md`](DOCKER.md)) |

## Quick start

```bash
composer install
(cd ui && npm ci && npm run build:host)   # the React bundle, into shells/standalone/public/build
APP_DEBUG=1 composer install:db   # create and seed the SQLite schema (seed:demo runs only with debug on)
composer serve              # http://localhost:8080  (login: demo@middag.io; password from DEMO_USER_PASSWORD, or the one seed:demo printed)
composer test               # PHPUnit against the real stack, in-memory SQLite
composer check              # PHP-CS-Fixer, Rector (dry run), PHPStan
```

`composer serve` runs the web app only. The async work waits on the durable `async`
transport until a worker consumes it (`composer worker:consume`, in a second terminal):
the SLA escalation, and the new-ticket mail with the ticket summary it writes and
attaches. Without a worker, a created ticket sends no mail, writes no summary file, and
`MAIL_CAPTURE=1` leaves `var/mail/` empty.

Three logins are seeded: `demo@middag.io` is the help-desk supervisor (`helpdesk:access`
and `helpdesk:supervise`), `agent@middag.io` is an agent (`helpdesk:access` only), and
`plain@middag.io` holds no help-desk capability. No password is fixed: it comes from
`DEMO_USER_PASSWORD`, or `seed:demo` generates one and prints it once.

CI runs this block as written (the `quickstart` job) and checks that the login page and the
bundle answer 200; the E2E suite lives in `e2e/` ([`e2e/README.md`](e2e/README.md)).

### Routes

| Route | Returns |
|---|---|
| `GET /` | dashboard |
| `GET /tickets` · `GET /tickets/{id}` | ticket queue, filtered, sorted and paged on the server (the table keeps its state under its block key: `tickets[search]`, `tickets[filter][status]`, `tickets[filter][priority]`, `tickets[sort]`, `tickets[direction]`, `tickets[page]`, `tickets[per_page]`), and ticket detail (breadcrumbs, status lifecycle, tabs) |
| `GET /tickets/new` → `POST /tickets/new` → `POST /tickets/new/confirm` | the ticket wizard |
| `POST /tickets` · `GET /tickets/{id}/edit` · `PUT /tickets/{id}` | web create, edit and update (PRG) |
| `POST /tickets/{id}/close` | the "Close ticket" action: a redirect for a browser, an `ActionResult` for JSON |
| `GET /tickets/{id}/attachments` · `POST /tickets/{id}/attachments/upload` · `POST /tickets/{id}/attachments` · `GET /tickets/{id}/attachments/{attachment}` | ticket attachments: the upload (stored as pending under an upload token), the attach by that token, and the download |
| `GET /agents/{id}/panel` · `POST /agents/{id}/panel` | the editable side panel of an agent; `403` without `helpdesk:supervise` |
| `GET /agents` · `GET /agents/{id}` · `GET /customers` · `GET /parity` · `GET /coverage` | help-desk pages |
| `GET /help` · `GET /login` | public pages |
| `POST /login` · `POST /logout` | session auth |
| `POST /api/tickets` | JSON `201`, validated by the `rules()`-array `CreateTicketRequest` |
| `POST /api/tickets/dto` | JSON `201`, the typed `TicketDto` bound by `#[MapRequestPayload]` |
| `GET /api/entities/customers` · `GET /api/entities/agents` | entity-picker sources |
| `GET /ui/page` · `GET /ui/fragment` | a full `PageContract` and a partial `Fragment` as JSON |

### Console

```bash
php shells/standalone/bin/console install:db                       # schema and migrations
php shells/standalone/bin/console seed:demo                        # sample data and the standalone logins (dev/test)
php shells/standalone/bin/console user:create ops@example.com Ops -c helpdesk:access   # one login, password prompted
php shells/standalone/bin/console migrate:discover                 # the #[Table] descriptors
php shells/standalone/bin/console messenger:consume async scheduler_default   # the worker (SLA escalation, new-ticket mail) and the scheduler
php shells/standalone/bin/console messenger:failed:show            # the failure transport
php shells/standalone/bin/console debug:scheduler                  # the recurring commands
```

### Environment

Read through one reader (`$_ENV`, then `$_SERVER`, then `getenv()`):

| Variable | Effect |
|---|---|
| `DATABASE_URL` | DBAL URL; default `pdo-sqlite:///<shell>/var/demo.sqlite` (`.env.test` sets `pdo-sqlite:///:memory:`) |
| `APP_DEBUG` | `1` renders a debug stack trace on a server error, and lets `seed:demo` (and so `composer install:db`) seed the demo logins and tickets |
| `LOG_LEVEL` | minimum log level; default `debug` |
| `MAIL_CAPTURE` | `1` writes each mail as JSON under `var/mail/` instead of the null mailer; the new-ticket mail is sent by the worker, so it appears only once a worker runs |
| `HELPDESK_WEBHOOK_URL`, `HELPDESK_WEBHOOK_SECRET` | a signed POST per created ticket, retried with backoff |
| `DEMO_FAULT_MODE` | `1` opens the test routes `GET /_test/crash`, which answers with the 500 error page, and `GET /_test/outbox`, which lists the captured mail. They are registered in `dev` and `test` only and need `helpdesk:supervise`. Used by the E2E fault server. The standalone maintenance gate reads `var/maintenance.flag` whether or not this flag is set |

## Renderer extensions

`ui/src/app/register.ts` registers the free renderer's shells, layouts and blocks, plus
three host extensions: an `auth` shell that replaces the one the package ships, and the
`sparkline` and `tag_chips` cells.

## Notes

- **Local libraries.** The framework and ui resolve from their releases in
  `composer.lock`. To work against local clones, add a path repository and run
  `composer update middag-io/framework middag-io/ui`; never commit it:
  ```json
  "repositories": [
    {"type": "path", "url": "../middag-php-framework", "options": {"symlink": true}},
    {"type": "path", "url": "../middag-php-ui", "options": {"symlink": true}}
  ]
  ```
- **Transports.** The web app queues async commands on the durable Doctrine transport
  `async`, with `failed` as the failure transport (`shells/standalone/app.php`); a worker
  (`composer worker:consume`) consumes them in another process.

## Versioning

The demo is a member of the open-source `middag-php-*` version family, which
shares only the MAJOR. It is an example application: only its latest release is
supported. See
[Versioning and compatibility](https://docs.middag.dev/libraries/reference/versioning-and-compatibility).
The release version is also the Docker image tag.

There are no upgrade notes before `2.0.0`: the move to 2.x is a clean cut, and
[`UPGRADING.md`](UPGRADING.md) starts with `2.0.0`.

## Maintenance

These libraries are maintained by MIDDAG for its own products. External issues and pull requests are handled on a best-effort basis. Security reports follow [`SECURITY.md`](SECURITY.md) (contact security@middag.io). For anything else, write to opensource@middag.io. The family versioning policy is at https://docs.middag.dev/libraries/reference/versioning-and-compatibility/

## Contributing

See [`CONTRIBUTING.md`](CONTRIBUTING.md). Pull requests target `main`; commits follow
[Conventional Commits](https://www.conventionalcommits.org/); `composer check && composer test`
must be green. License: **Apache-2.0**.
