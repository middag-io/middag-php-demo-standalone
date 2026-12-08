---
title: 'Licensing per folder: Apache-2.0 for the domain and the standalone shell, GPL for the host shells, one SPDX line per file and a license set in every artifact'
status: accepted
date: 2026-12-04
last-updated: 2026-12-06
lang: en
domains: [demo, licensing, distribution, legal]
deciders: [leadership]
decision: 'The license follows the folder: the repository root files and every folder not named otherwise, domain/, ui/, e2e/, bin/, tests/ and shells/standalone are Apache-2.0; shells/moodle is GPL-3.0-or-later (Moodle plugins directory); shells/wordpress is GPL-2.0-or-later (WordPress convention) and its LICENSE states that the built artifact, which bundles the Apache-2.0 domain, is distributed under the GNU GPL version 3 because Apache-2.0 is compatible with GPLv3 and not with GPLv2-only; every covered source file carries one SPDX-License-Identifier line and one or more SPDX-FileCopyrightText lines, the identifier matching its folder, every composer.json carries the license of its folder, NOTICE names each folder license, bin/build-target puts the LICENSE of the target, the NOTICE and the LICENSES/ texts of the identifiers it ships into each zip and fails when a vendored Composer package or an npm package of the UI bundle is not compatible with the target, and LicensePerFolderTest and BuildTargetLicenseTest fail a wrong, missing or doubled header, a wrong license field and a zip without its license files.'
related: [DEMO-001, DEMO-002, FW-011, 'middag-php-moodle:MDL-026', 'middag-php-wordpress:WP-011']
enforced_by:
  tests: [tests/Build/LicensePerFolderTest, tests/Build/BuildTargetLicenseTest]
  docs: [docs/decisions/DEMO-003-licensing-per-folder.md, LICENSE, NOTICE, LICENSES/, shells/moodle/LICENSE, shells/wordpress/LICENSE]
---

# DEMO-003: Licensing per folder: Apache-2.0 for the domain and the standalone shell, GPL for the host shells, one SPDX line per file and a license set in every artifact

## Context

DEMO-001 builds three artifacts from one source: a standalone app, a Moodle plugin and a WordPress plugin. The repository is Apache-2.0. The two host artifacts are distributed through plugin directories that set their own license terms:

- **Moodle.** Moodle is GPL-3.0-or-later and the Moodle plugins directory accepts a plugin only under a GPL-3.0-or-later compatible license; the plugin states it in its `LICENSE`. Third-party code bundled in a plugin, JavaScript included, is declared in `thirdpartylibs.xml` with its license.
- **WordPress.** WordPress is GPL-2.0-or-later and the WordPress plugin directory requires every file of a plugin, bundled libraries included, to be under a GPL-compatible license. Plugins state `GPL-2.0-or-later` by convention.

The two requirements meet the Apache-2.0 domain at one point. The Apache-2.0 license is compatible with GPLv3 and is not compatible with GPLv2-only. A WordPress plugin whose own files are GPL-2.0-or-later and that bundles Apache-2.0 code is compatible only because "or later" lets the recipient take GPLv3 for the combined work. A reader who sees `GPL-2.0-or-later` on the plugin and `Apache-2.0` on `domain/` and no explanation will conclude that the plugin is broken, or will relicense a file by hand.

Without a rule the tree also drifts: a new file is copied from another folder with its header, a shell composer file says `MIT` because a template did, a zip ships without the license text it is distributed under, and a vendored package under a license that the host terms refuse enters through a `composer update`. This record fixes the license of each folder, the header of each file, what each artifact carries and the tests that fail a mistake. This record states the project's licensing decision and its reasoning; it is not legal advice.

## Decision

### The license follows the folder

| Folder | License (SPDX) | Why |
|---|---|---|
| repository root files and every folder not named below (`domain/`, `ui/`, `e2e/`, `bin/`, `tests/`, `docs/`, `.github/`, `docker/`, `db/`, `hooks/`, `public/`, `src/`) | `Apache-2.0` | The demo is open source under Apache-2.0. `tests/`, `e2e/` and `bin/` are never in a host artifact, so they never meet GPL code in one work. A file that DEMO-001 moves from `src/` into `domain/` or a shell takes the license of its new folder in the same commit. |
| `shells/standalone/` | `Apache-2.0` | The standalone artifact is the app on its own process (DEMO-001); nothing in it asks for a GPL. |
| `shells/moodle/` | `GPL-3.0-or-later` | Moodle plugins directory. |
| `shells/wordpress/` | `GPL-2.0-or-later` | WordPress convention and plugin directory. The artifact as a whole is under the GNU GPL version 3 (see below). |

A folder boundary is a license boundary (DEMO-001, "Deliberate exceptions"). Moving a file between folders changes its header in the same commit. A host shell never gets a file that is also in `domain/`, so no file has two licenses.

### Licenses of the three artifacts

| Artifact | Own code | `domain/` and `ui/dist/` | Distributed as a whole under |
|---|---|---|---|
| standalone | Apache-2.0 | Apache-2.0 | Apache-2.0 |
| Moodle zip | GPL-3.0-or-later | Apache-2.0 | GNU GPL version 3 |
| WordPress zip | GPL-2.0-or-later | Apache-2.0 | GNU GPL version 3 |

In a host artifact `domain/` keeps its Apache-2.0 headers and is not relicensed. The combined work is distributed under the GPL because the GPL terms of the shell reach the whole work, and Apache-2.0 code can be combined into a GPLv3 work (the FSF position). The combined work is offered under GPLv3 because that is the version Apache-2.0 is compatible with; the shell's own files keep "or later". The Apache-2.0 notices of the domain stay in place, and `NOTICE` travels with it (Apache-2.0 section 4(d)). The WordPress shell's files say `GPL-2.0-or-later`, and the recipient of the zip takes the combined work under GPLv3, an option that "or later" grants. No file anywhere says `GPL-2.0-only`, and the build refuses such a vendored package (see "Vendored packages", a conservative policy).

`shells/wordpress/LICENSE` is the GPL-2.0-or-later text with a note on top. The note states, in this order: the files of this folder are GPL-2.0-or-later; the built plugin bundles `domain/` under Apache-2.0, which is compatible with GPLv3 and not with GPLv2-only; the built plugin is therefore distributed under the GNU GPL version 3, the text of which is in `LICENSES/GPL-3.0-or-later.txt`. The plugin header of the main file keeps the WordPress convention (`License: GPL-2.0-or-later`, with `License URI`) and the note sits beside it in `LICENSE`.

`shells/moodle/LICENSE` is the GPL-3.0 text, with no note: Moodle and the domain meet under GPLv3 without a version gap.

### SPDX header

Every covered source file carries exactly one `SPDX-License-Identifier` and one or more `SPDX-FileCopyrightText` lines in its leading comment (a file with contributor copyright, or code kept from another project, has several copyright lines, as REUSE and Apache-2.0 section 4(c) expect), and no other `SPDX-License-Identifier`:

```
SPDX-License-Identifier: <id of the folder>
SPDX-FileCopyrightText: 2026 MIDDAG
```

The copyright line is repeated for each holder.

The identifier is one SPDX id: a compound SPDX expression (`OR`, `AND` or `WITH`) is refused on purpose, because each folder grants one license and a choice or an exception would widen it.

- **PHP.** In the first comment of the file, after `<?php` and before `declare(strict_types=1)`, as `//` lines. A Moodle file keeps the standard Moodle boilerplate comment (Moodle's code checker requires it) and the SPDX lines follow the boilerplate. The WordPress main file carries them inside its plugin header comment, which stays within the first 8 KB.
- **TypeScript, TSX, JavaScript and shell scripts** (the covered extensions above): as `//` or `#` lines at the top, after the shebang when there is one.
- **Covered files** are exactly those with the extensions `.php`, `.ts`, `.tsx`, `.mts`, `.cts`, `.js`, `.jsx`, `.mjs`, `.cjs`, `.sh`, or no extension and a `#!` first line, outside `vendor/`, `node_modules/`, `var/` and `ui/dist/`. Everything else is not covered (manifests, lock files, `*.yml`, `*.css`, `*.sql`, `*.twig`, `Makefile`, `Dockerfile`, `*.po`, `*.xml`, Markdown, images, generated files).
- **Test fixtures** that are meant to break a rule are stored with a `.fixture` suffix and are not read as source; the files that read them carry headers as any other.

A header with the SPDX id of another folder fails, even when the license is "more open": an `Apache-2.0` header in `shells/moodle/` fails, and so does a GPL header in `domain/`.

### Manifest fields

The `license` field of each manifest is the license of its folder: root `composer.json` and `shells/standalone/composer.json` `Apache-2.0`; `shells/moodle/composer.json` `GPL-3.0-or-later`; `shells/wordpress/composer.json` `GPL-2.0-or-later`. The field is a single SPDX id, never an array (a Composer array means "or", which would grant a choice that the folder does not give). The `package.json` of `ui/` and `e2e/` carry `"license": "Apache-2.0"`. The WordPress main file's plugin header says `License: GPL-2.0-or-later` with a `License URI`, and the WordPress `readme.txt` carries `License: GPL-2.0-or-later` and the same `License URI` (the directory reads both and flags a plugin whose two disagree). The boilerplate comment of each Moodle file says GPL version 3 or later, in agreement with the SPDX line.

### `LICENSE`, `LICENSES/` and `NOTICE`

- Root `LICENSE`: the Apache-2.0 text. `shells/moodle/LICENSE` and `shells/wordpress/LICENSE` as above. `shells/standalone/` has no `LICENSE` of its own: the root one is its license.
- `LICENSES/` at the root holds one file per SPDX id the repository uses: `Apache-2.0.txt`, `GPL-3.0-or-later.txt`, `GPL-2.0-or-later.txt`. This is the layout of the REUSE specification, so a header always resolves to a text.
- Root `NOTICE` keeps the Apache-2.0 attribution block and adds a "Licenses by folder" section with the table of this record, the sentence that the Moodle and WordPress artifacts bundle `domain/` under Apache-2.0 and are distributed under the GNU GPL version 3, and the pointer to each `LICENSE`. `NOTICE` is one tracked file; the build does not rewrite it.

### What `bin/build-target` puts in each zip

`bin/build-target` (DEMO-001, "Loading the domain without a copy") adds these steps:

1. **`LICENSE`.** The artifact root `LICENSE` is the license file of the shell: standalone, the root `LICENSE`; Moodle, `shells/moodle/LICENSE`; WordPress, `shells/wordpress/LICENSE`. The Moodle and WordPress files arrive with step 1 of the build (they are tracked files of the shell folder); the standalone one is copied from the root.
2. **`NOTICE`.** The root `NOTICE`, unchanged, at the artifact root.
3. **`LICENSES/`.** One text for each SPDX id found in the headers of the staged files outside `vendor/`, copied from `LICENSES/`. A header whose id has no text in `LICENSES/` fails the build. The WordPress zip always holds `GPL-3.0-or-later.txt` as well, because the `LICENSE` note points to it.
4. **Headers untouched.** The build never edits, strips or adds a header. `domain/` is copied byte for byte (DEMO-001) and keeps `Apache-2.0` inside host zips.
5. **Moodle `thirdpartylibs.xml`.** The Moodle zip gets a `thirdpartylibs.xml` written from the vendored packages (`composer licenses` over the installed artifact) and from the module list of the UI bundle (item 7): one `<library>` per vendored package (`vendor/<name>`), one per npm package of the bundle (`ui/dist`) and one for `domain/`, each with `location`, `name`, `version`, `license` and `licenseversion` in Moodle's vocabulary as Moodle core's `lib/thirdpartylibs.xml` writes it (`domain/`: `Apache` / `2.0`; `BSD-3-Clause`: `BSD` / `3-Clause`; `OFL-1.1`: `SIL OFL` / `1.1`; the operands of an `AND` joined by `/`), mapped from the SPDX id by the table `MOODLE_LICENSES` of `tests/Build/LicenseRules.php`; an id with no mapping fails the build. It is a build output and is never committed.
6. **Vendored packages.** `vendor/` keeps the `LICENSE`, `LICENCE`, `COPYING` and `NOTICE` files its packages ship; the build removes none of them (Apache-2.0 section 4(d) asks the `NOTICE` of a component to travel).
7. **UI bundle licenses.** The source is the module graph of the bundle, not the installed tree: a Rollup plugin of the host-neutral build (`ui/vite.third-party.ts`) maps every module and asset Rollup bundled to the package that owns it, and also reads the `//#region node_modules/<package>/` markers of a bundled file that is itself a pre-built bundle (the ui library ships its dependencies inside its own chunks), so a package that is installed but not bundled is never listed and a package bundled inside the library is. It writes `ui/dist/.vite/third-party.json` (name, version, declared SPDX expression, bundled module count) and `ui/dist/THIRD-PARTY-LICENSES.txt` (the license text each package ships), which `bin/build-target` copies into each zip. The vendored d3 modules of `victory-vendor` count under their own packages (`d3-scale` and the rest, ISC); `victory-vendor` itself declares `MIT AND ISC`, which passes because both operands are in the list. The build fails when an npm package has no declared license or one outside the list of its target. The WordPress directory requires every bundled file to be GPL-compatible, and Moodle requires bundled JavaScript to be declared; this step covers both.

### Vendored packages

After `composer install`, the build reads `composer licenses --format=json --no-dev` over the staging directory and fails the build when a package has no declared license, or a license outside the list of its target:

- **standalone:** `MIT`, `BSD-2-Clause`, `BSD-3-Clause`, `ISC`, `0BSD`, `Apache-2.0`, `MPL-2.0`, `LGPL-2.1-or-later`, `LGPL-3.0-or-later`, and `OFL-1.1` for fonts (the SIL Open Font License governs only the font files, allows bundling them with any software and asks no license of the work that embeds them, so it is compatible with the GPL distribution of the host zips);
- **Moodle and WordPress zips:** the same list, plus `GPL-3.0-or-later` and `GPL-2.0-or-later`.

`GPL-2.0-only`, `GPL-3.0-only` in a host zip, `AGPL-*` and any non-SPDX license are refused in every zip. This keeps the sentence "compatible with GPLv3" true for what the zip holds, not only for `domain/`. A package that declares an array passes when any element is in the list of the target (a Composer array means "or"). Deprecated ids are normalised before comparison (`GPL-2.0` becomes `GPL-2.0-only`, `GPL-3.0` becomes `GPL-3.0-only`, `X+` becomes `X-or-later`). A compound `OR` expression passes on the same rule. Refusing `GPL-3.0-only` is a conservative policy, not a legal necessity: in a GPLv3 combined work it is legally usable. The vendor tree is not prefixed or rewritten by the build, which keeps each package's license files at their own path (FW-011). The npm packages of the UI bundle follow the same lists and rules; a bundle with a script and no module list fails the build. The lists are the constant `VENDOR_LICENSES` of `tests/Build/LicenseRules.php`, which `bin/build-target` and the tests share; a change of a list is a change of this record.

### The check in CI

`tests/Build/LicensePerFolderTest` runs on plain PHPUnit with no host and no network, and the CI workflow runs it as its own required step named "License per folder", before the E2E jobs. It reads every tracked file with `git ls-files`, so an untracked scratch file does not pass or fail it. `tests/Build/BuildTargetLicenseTest` builds the three zips and reads them. A purity check, if CI has one (or when the pending DEMO-001 work adds it), does not read `LICENSE*`, `LICENSES/` or `NOTICE`, because the GPL text contains words that a purity grep would otherwise match.

## Symfony/Laravel reference

**Symfony.** Each Symfony component is a package with one license, declared in its `composer.json` as `"license": "MIT"` and with its own `LICENSE` file at the package root (checked on an installed `symfony/console`: `composer.json:7` and `LICENSE`). A package never mixes licenses inside itself, and an application that bundles several of them carries all their `LICENSE` files in `vendor/`.

**Laravel.** The `illuminate/*` components follow the same rule: each declares `"license": "MIT"` and carries a `LICENSE.md` (its `composer.json` license field and `LICENSE.md` at the package root).

Neither framework needs a per-folder rule because each package has one license. This record applies the same rule to a repository that produces three distributions with three licenses, taking the folder as the unit that a package is in those frameworks: one license per folder, declared in the manifest and in a `LICENSE` file, with the text delivered by the build into the zip that carries the code.

## Deliberate exceptions

- **The WordPress shell says `GPL-2.0-or-later` and the WordPress zip is under the GNU GPL version 3.** Two statements, both true: the first is the license of the shell's own files, the second the license of the combined work that bundles the Apache-2.0 domain. The note in `shells/wordpress/LICENSE` and the "Licenses by folder" section of `NOTICE` carry the explanation. Writing `GPL-3.0-or-later` on the shell files instead would drop the convention of the WordPress directory and would also close a door for contributors who take the shell under GPLv2.
- **`domain/` stays Apache-2.0 inside GPL zips.** Relicensing it at build time would make the zip differ from the source, which DEMO-001 forbids (byte-identical copy). The GPL terms of the shell apply to the work as a whole. The source repository is an aggregate of separately licensed folders; only a built zip is a combined work.
- **No dual license on a file.** Each file has one `SPDX-License-Identifier`. A file that would need an `OR` expression is a sign that it is in the wrong folder.
- **Tests and E2E for the host shells are Apache-2.0.** `tests/Shells/Moodle/` and `tests/Shells/WordPress/` are never in a zip, so they never form a combined work with the GPL shells. The license of a file follows its folder, not its subject.
- **Moodle boilerplate and SPDX side by side.** Moodle's code checker requires its boilerplate comment, which names GPL-3.0-or-later in prose. The SPDX line repeats it in machine-readable form; the test accepts both and requires that they do not disagree.
- **If a legal review changes the split.** A different split (for example, a GPL domain) changes this record first and the headers after. No header changes ahead of the record.

## Tests that prove it

Tests under `tests/Build/` run on plain PHPUnit. `BuildTargetLicenseTest` builds the three zips with `bin/build-target` from the committed lock files, the same way `BuildTargetArtifactTest` does.

| Clause | Test | State |
|---|---|---|
| Every tracked covered file (the exact extension set of "SPDX header") has exactly one `SPDX-License-Identifier` and one or more `SPDX-FileCopyrightText` lines in its leading comment, in the right place for its language | `tests/Build/LicensePerFolderTest` (`everySourceFileHasOneSpdxIdAndACopyrightLine`, `headerSitsInTheLeadingComment`, `noFileHasTwoSpdxIds`) | coded |
| The root files, `domain/`, `ui/`, `e2e/`, `bin/`, `tests/` and `shells/standalone/` carry `Apache-2.0` | `tests/Build/LicensePerFolderTest` (`rootAndStandaloneFilesAreApache`) | coded |
| `shells/moodle/` carries `GPL-3.0-or-later`, with the Moodle boilerplate and the SPDX line in agreement | `tests/Build/LicensePerFolderTest` (`moodleShellFilesAreGpl3OrLater`, `moodleBoilerplateAgreesWithSpdx`) | coded |
| `shells/wordpress/` carries `GPL-2.0-or-later`, and the main file's plugin header and `readme.txt` agree on `License: GPL-2.0-or-later` and `License URI` | `tests/Build/LicensePerFolderTest` (`wordpressShellFilesAreGpl2OrLater`, `wordpressPluginHeaderLicense`, over the header and `shells/wordpress/readme.txt` together) | coded |
| No GPL id outside the host shells, no Apache id inside them, no `GPL-2.0-only`, `AGPL-*` or `OR` expression anywhere | `tests/Build/LicensePerFolderTest` (`noGplOutsideHostShells`, `noApacheInsideHostShells`, `noRefusedOrCompoundIdentifier`) | coded |
| The `license` field of each `composer.json` and `package.json` is the single SPDX id of its folder | `tests/Build/LicensePerFolderTest` (`composerLicenseFieldsMatchTheFolder`, `packageJsonLicenseFieldsMatchTheFolder`) | coded |
| Root `LICENSE` is byte-identical to `LICENSES/Apache-2.0.txt`; `shells/moodle/LICENSE` to `LICENSES/GPL-3.0-or-later.txt`; `shells/wordpress/LICENSE` is the note followed by `LICENSES/GPL-2.0-or-later.txt` byte for byte; each `LICENSES/*.txt` matches the SHA-256 stored in the test; the note carries the three statements in order, ending in "distributed under the GNU GPL version 3" | `tests/Build/LicensePerFolderTest` (`licenseFilesAreByteIdenticalToTheirTexts`, `wordpressLicenseCarriesTheArtifactNote`) | coded |
| `LICENSES/` holds a text for every SPDX id used in the tree, and none unused | `tests/Build/LicensePerFolderTest` (`licensesDirectoryMatchesUsedIds`) | coded |
| `NOTICE` keeps the Apache-2.0 block and names every folder license and the GNU GPL version 3 distribution of the host zips | `tests/Build/LicensePerFolderTest` (`noticeNamesEachFolderLicense`) | coded |
| The test fails on its fixtures: a wrong id per folder, a missing header, a doubled header, a wrong `license` field | `tests/Build/LicensePerFolderTest` (`wrongHeaderFixturesFail`, over `tests/Build/Fixtures/License/`, files with the `.fixture` suffix) | coded |
| The test fails on a `LICENSE` fixture without the note | `tests/Build/LicensePerFolderTest` (`wordpressLicenseCarriesTheArtifactNote`, over `tests/Build/Fixtures/License/wordpress-license-without-note.txt.fixture`) | coded |
| Each zip holds its `LICENSE` (the right text for its target) and the root `NOTICE`, byte for byte | `tests/Build/BuildTargetLicenseTest` (`eachZipCarriesItsLicenseAndNotice`) | coded |
| Each zip holds `LICENSES/<id>.txt` for every id in its headers; the WordPress zip also holds `GPL-3.0-or-later.txt` | `tests/Build/BuildTargetLicenseTest` (`licensesDirectoryHasEveryShippedId`, `wordpressZipHoldsGpl3Text`) | coded |
| `domain/` keeps its `Apache-2.0` headers in the host zips and no header is edited, stripped or added by the build | `tests/Build/BuildTargetLicenseTest` (`domainKeepsItsApacheHeaders`, `buildNeverEditsHeaders`) | coded |
| The Moodle zip has `thirdpartylibs.xml` with `domain/` as `Apache` / `2.0`, one entry per locked Composer package and per npm package, every license mapped from its SPDX id to Moodle's vocabulary (an unmapped id fails the build), and it is not in the repository | `tests/Build/BuildTargetLicenseTest` (`moodleZipHasThirdpartylibs`, `thirdpartylibsIsNotCommitted`) | coded |
| The build fails on a vendored package with no license, a refused license, or one outside the list of its target | `tests/Build/BuildTargetLicenseTest` (`vendoredLicensesAreCompatibleWithTheTarget`, `refusedVendorLicenseFailsTheBuild`) | coded |
| The `LICENSE`, `LICENCE`, `COPYING` and `NOTICE` files of the vendored packages are the same list before and after the build | `tests/Build/BuildTargetLicenseTest` (`vendorKeepsItsLicenseAndNoticeFiles`) | coded |
| `ui/dist/THIRD-PARTY-LICENSES.txt` is in each zip and the build fails on an npm package of the bundle's module graph with no license or one outside the list of its target (over `tests/Build/Fixtures/License/third-party-refused.json.fixture`); the real bundle lists no package outside the lists and no non-free icon set | `tests/Build/BuildTargetLicenseTest` (`npmLicensesAreCompatibleWithTheTarget`, `theRealUiBundleListsOnlyAcceptedPackages`) | coded |
| Array, deprecated and `OR` license declarations are compared by the rule above | `tests/Build/BuildTargetLicenseTest` (`composerLicenseArraysAndDeprecatedIdsAreNormalised`) | coded |
| CI runs the check as a required step named "License per folder" | `.github/workflows/ci.yml` (step `License per folder`, `vendor/bin/phpunit --filter LicensePerFolderTest`) | coded |

## Consumer impact

- **Someone who installs the Moodle or WordPress plugin** gets a zip that states its license in `LICENSE`, carries the texts of every license it uses in `LICENSES/`, keeps the Apache-2.0 notice of the domain in `NOTICE`, and, for Moodle, lists its bundled code in `thirdpartylibs.xml`. The plugin directory reads the license it expects.
- **Someone who forks the demo** reads the license of a file from its header and the license of the folder from its manifest and `LICENSE`, and the two agree because a test says so. To reuse the domain in a GPL plugin, the Apache-2.0 headers stay and `NOTICE` travels.
- **A contributor** adds the two SPDX lines to every new source file with the id of its folder. The test names the file and the expected id when a header is missing or wrong. Moving a file between a host shell and another folder changes its header in the same commit.
- **A maintainer** who adds a Composer package to a shell sees the build fail when its license is outside the list of the target, before a zip exists.
- **Existing code.** The repository today carries the root `LICENSE` and `NOTICE` and no per-file headers. The change that applies this record adds the headers, `LICENSES/`, the `license` fields, the "Licenses by folder" section of `NOTICE`, the shell `LICENSE` files as each shell lands, the build steps above and the two test classes; it changes no behavior of the app.
- **middag-io/moodle and middag-io/wordpress.** Nothing changes in the adapters that supply the host shells (`middag-php-moodle:MDL-026`, `middag-php-wordpress:WP-011`). Both are consumed through their own license terms, which the vendored-license check reads like any other package.
- **Reviewers.** A pull request that adds a file checks one thing here: the header id is the license of the folder. A pull request that touches the list of allowed vendored licenses, a `LICENSE` file or the WordPress note changes this record in the same change.
