# DOCKER.md — run the Demo standalone in Docker

A single PHP 8.4 image serves the PSR-15 app (built-in server) + the Messenger
worker. DB = **SQLite file** (`shells/standalone/var/demo.sqlite`), no external DB
server. The image also builds the `ui/` layer (React + Vite, `@middag-io/react`) in a
separate `ui` stage and copies the bundle to `shells/standalone/public/build`, so a bare `docker run` serves the complete,
styled app. A profile-gated Node service runs the Vite dev server for frontend work.

## TL;DR

```bash
docker compose up --build         # web (8080) + worker
open http://localhost:8080        # demo login (seeded in standalone_users)
```

Every boot of the web service: the entrypoint creates `shells/standalone/var/`,
installs vendor (if missing), and runs `shells/standalone/bin/console install:db` and
`seed:demo`. It is idempotent: the first boot creates and seeds the SQLite DB; a later
boot on an existing `shells/standalone/var/demo.sqlite`
applies the newer schema versions and re-applies the demo users' capabilities,
and leaves the help-desk data alone.

## Dockerfile only (no compose)

```bash
docker build -t middag-demo-standalone:dev .
docker run --rm -p 8080:8080 middag-demo-standalone:dev          # serve
docker run --rm middag-demo-standalone:dev worker                # worker
docker run --rm middag-demo-standalone:dev composer test         # phpunit
```

Without a volume the SQLite DB is ephemeral (dies with the container). To persist
it, mount the shell's var directory:
`-v "$PWD/shells/standalone/var:/app/shells/standalone/var"`.

## Worker and failed messages

The `worker` command runs `messenger:consume async scheduler_default --time-limit=3600
--memory-limit=128M`: the durable Doctrine `async` transport (the SLA escalation, and the
new-ticket mail with the ticket summary it writes and attaches) and the scheduler transport
(the SLA sweep every 5 minutes, the daily stale reminder). The worker exits after an
hour or once it uses 128 MB, and the compose `worker` service has
`restart: unless-stopped`, so a fresh process takes over. A plain `docker run` of the
`worker` command needs `--restart unless-stopped` for the same behaviour. A message that fails for good (or exhausts its retries)
goes to the `failed` transport:

```bash
docker compose run --rm worker php shells/standalone/bin/console messenger:failed:show
docker compose run --rm worker php shells/standalone/bin/console messenger:failed:retry
```

## Handy commands

```bash
docker compose up --build              # web + worker (default)
docker compose run --rm app composer test          # run tests
docker compose run --rm app php shells/standalone/bin/console   # list console commands
docker compose exec app sh                         # shell into the web container
docker compose down                                # stop
```

## Extras (profiles — do not start on a default `up`)

```bash
docker compose --profile redis up      # + Redis on :6379 (validate cache/session/transport)
docker compose --profile ui up         # + Vite dev server (HMR) for ui/
```

- **redis**: there is no Redis wiring in the demo today. The service is here only
  to experiment (point Messenger session/cache/transport at Redis).
- **ui**: runs `npm install` and the Vite dev server in `ui/` with HMR. The
  production bundle that the PHP shell (the `inertia` option of `shells/standalone/app.php`)
  references is built by the image's `ui` stage into `public/build`.

## Notes

- **Credentials.** None. `middag-io/framework` and `middag-io/ui` are on
  Packagist (Apache-2.0) and composer resolves them from the committed
  `composer.lock`; the `ui` stage installs `@middag-io/react` from the public npm
  registry.
- **dev = bind mount.** `.:/app` in compose: editing code reflects immediately.
  `vendor` and `ui/node_modules` are anonymous volumes (so they don't shadow what
  the image installed).
- **Runtime packages.** `symfony/console`, `doctrine/dbal` and
  `symfony/doctrine-messenger` are in `require`: the console, the database and the
  durable queue need them.
- **Environment.** `APP_ENV`, `APP_DEBUG` and `DATABASE_URL` come from the environment
  (the Dockerfile and compose set them); `shells/standalone/.env.example` lists the rest.
- **Serving static assets.** `serve` uses `php -S ... shells/standalone/public/index.php` (same as the
  composer `serve` script), which routes everything through the kernel. The image
  serves the prebuilt bundle from `shells/standalone/public/build`. In dev, Vite (the `ui` profile)
  serves assets with HMR.
