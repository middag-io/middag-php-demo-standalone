# Contributing

Thanks for your interest in `middag-io/demo-standalone`. This is the **standalone
proof harness** for the MIDDAG OSS stack: a real, runnable help-desk application
that boots `middag-io/framework` + `middag-io/ui` with **no Moodle/WordPress host
and no proprietary `middag-io/core`**, exercising each OSS `@api` area and proving
it with a test.

## Scope

This repository is a **demonstration**, not a library. Its job is to stay a
**faithful, minimal, runnable** example of the published OSS packages. That shapes
what belongs here:

- **Keep it representative.** New surface lands when it demonstrates a real
  framework/ui capability (a concern, an `@api`, a wiring pattern) — and comes with
  a test that proves it. No speculative app features.
- **Behaviour belongs upstream.** A bug in the kernel, bus, forms, validation, or
  contracts is a `middag-io/framework` / `middag-io/ui` issue. Fix it there; the
  demo only *uses* those packages. If you find such a gap, note it (see the
  README's upstream-gap notes) rather than working around it silently here.
- **No host, no core.** The demo never imports a host API (Moodle/WordPress) or the
  proprietary core. That boundary is the whole point.

## Workflow

1. Fork and clone.
2. Create a feature branch off `main`.
3. Run the full suite locally before pushing: `composer check && composer test`.
4. Open a pull request against `main`. To bring a long-lived branch up to date,
   merge `main` into it; never rebase or force-push a branch with an open PR.

### Running the demo locally

```bash
composer install
composer install:db    # create + seed the SQLite schema (login: demo@middag.io; password from DEMO_USER_PASSWORD, or the one seed:demo printed)
composer serve         # http://localhost:8080
composer test          # PHPUnit — boots the real stack against in-memory SQLite, no mocks
```

To iterate against **local clones** of the framework/ui instead of the published
packages, add a path repository and update (this is a local-only override — do not
commit it):

```json
"repositories": [
  {"type": "path", "url": "../middag-php-framework", "options": {"symlink": true}},
  {"type": "path", "url": "../middag-php-ui", "options": {"symlink": true}}
]
```

## Coding standards

- `declare(strict_types=1);` at the top of **every** PHP file.
- **PSR-12 plus the `@PhpCsFixer` ruleset**, enforced by PHP-CS-Fixer. `camelCase`
  for methods/properties, `PascalCase` for classes. The Apache-2.0 header is applied
  automatically — run `composer fix`.
- **PSR-4**: the namespace mirrors the path — `Middag\Demo\Helpdesk\<...>` under `domain/`, `Middag\Demo\Helpdesk\Shell\Standalone\<...>` under `shells/standalone/src/`.
- Explicit types on every signature. Target PHP `^8.2`; prefer enums, `readonly`,
  and `final` where they fit.
- Cover new behaviour with a test. `tests/` boots the real composition root
  (`shells/standalone/app.php`, environment `test`) against in-memory SQLite — no mocks — so a test failing loudly when
  the framework or ui drifts is the point.

## Quality gates

Everything green before you push:

```bash
composer check    # PHP-CS-Fixer + Rector (dry-run) + PHPStan (level 8)
composer test     # PHPUnit
composer fix      # auto-fix: PHP-CS-Fixer + Rector
composer fix:all  # style → rector → style (re-settles formatting after Rector)
```

- PHPStan runs at **level 8** with zero new errors. The four ignored errors of
  the WordPress uninstall carry their reason in `.phpstan.neon`; do not add an
  entry without one.
- PHP-CS-Fixer and Rector must be clean (the dry-run shows no diff).
- Line coverage of `domain/` and `shells/standalone/src` does not fall below
  **92.88%**. CI measures it once with PCOV, from `phpunit.xml`, in the
  coverage job of the shared workflow, and fails under the floor. It is a floor,
  not a target: raise it when the real figure rises, never lower it to make a
  pull request pass. Measure it the way CI does:

  ```bash
  XDEBUG_MODE=off php -d pcov.enabled=1 vendor/bin/phpunit --coverage-text
  ```

  Do not mark a test `#[CoversNothing]` to quiet a coverage warning: the
  attribute throws away everything that test covered.
- This is line coverage, which is not the `@api` coverage ledger of
  [`COVERAGE.md`](COVERAGE.md). The ledger counts which `@api` symbols of
  `middag-io/framework` and `middag-io/ui` the demo exercises; `composer
  check:coverage-md` regenerates it and fails on any diff. The two gates are
  independent and both must be green.

## Commit messages and branch

[Conventional Commits](https://www.conventionalcommits.org/):

```
type(scope): short summary

Longer body when the "why" isn't obvious.
```

- Types: `feat`, `fix`, `refactor`, `perf`, `docs`, `style`, `test`, `build`,
  `ci`, `chore`, `revert`.
- One scope per commit, lowercase — the `commit-msg` hook rejects comma-separated
  multi-scope subjects. Do **not** mark a breaking change with `!` or a `BREAKING CHANGE:`
  footer outside an open window: the hook accepts both, but the version family
  check refuses them. See [Versioning](#versioning)
  for when a `feat` or a breaking change can land.
- **Never** add `Co-Authored-By` trailers.
- The branch base is **`main`**.

## Versioning

Releases are cut by `release-please` from the Conventional Commit history on `main`.
The family policy has one normative copy: <https://docs.middag.dev/libraries/reference/versioning-and-compatibility/>. In short:

- Only the MAJOR is shared across the `middag-php-*` family; MINOR and PATCH are per library.
- The maintainers open and close each repository's `2.N` release window.
- A `feat:` needs an open `2.N` (or MAJOR) window. `!`, `BREAKING CHANGE:` and
  `Release-As:` are refused outside an open window.
- A dependency bump meant to ship a release is `fix(deps):`.

The `php-version-family-check / check` job reads the PR title and every non-merge
commit. A PR that waits on it stays open and is kept current by merging `main` into
it, never by rebase or force-push; re-run the check afterwards.

## Code of conduct

This project follows the [`CODE_OF_CONDUCT.md`](CODE_OF_CONDUCT.md). By
participating you agree to uphold it.

## Security

Found a security issue? Follow [`SECURITY.md`](SECURITY.md). Please do not open a
public issue for vulnerabilities.

## License

By contributing you agree your contribution is released under the Apache License
2.0, the same license as the project.

