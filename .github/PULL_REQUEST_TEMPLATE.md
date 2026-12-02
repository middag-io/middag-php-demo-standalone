<!--
Thanks for contributing to middag-io/demo-standalone!
Please fill in the sections below. PRs target the `main` branch.
-->

## Summary

<!-- What does this PR change, and why? Keep it focused on a single concern. -->

## Related issues

<!-- Link issues this PR addresses. Use "Closes #123" to auto-close on merge. -->

Closes #

## Type of change

<!-- Check all that apply. These mirror the Conventional Commit type used in your commit messages. -->

- [ ] `feat` — a new demonstration / wiring
- [ ] `fix` — a bug fix
- [ ] `refactor` — a code change that neither fixes a bug nor adds a feature
- [ ] `docs` — documentation only
- [ ] `test` — adding or correcting tests
- [ ] `chore` — tooling, build, or dependency changes
- [ ] `perf` — a performance improvement
- [ ] `style` — formatting only (no behavior change)
- [ ] This PR introduces a breaking change

<!--
Version family: only the MAJOR is shared; MINOR and PATCH are per library. The
maintainers open and close each repository's 2.N window. A `feat:` needs an open
2.N (or MAJOR) window; `!`, `BREAKING CHANGE:` and `Release-As:` are refused outside
an open window. See CONTRIBUTING.md#versioning and https://docs.middag.dev/libraries/reference/versioning-and-compatibility/
-->

## Scope check

<!--
This repo is a demonstration of the published OSS packages, not a library. Behaviour
belongs upstream in middag-io/framework or middag-io/ui. Confirm this PR keeps the
demo a faithful, runnable example and does not work around an upstream bug silently.
-->

- [ ] This change demonstrates a real framework/ui capability (and is covered by a test)
- [ ] No host (Moodle/WordPress) or proprietary-core imports were added

## Checklist

- [ ] Targets the `main` branch
- [ ] `php-version-family-check / check` passes, or the PR waits for the family window
- [ ] `composer check` passes locally
- [ ] `composer test` passes locally
- [ ] Commits follow Conventional Commits
- [ ] No `Co-Authored-By` trailers in any commit
- [ ] New behavior is covered by a test
