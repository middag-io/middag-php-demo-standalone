---
title: 'Same app, three targets: one domain folder, three shells, one ui build, one E2E suite'
status: accepted
date: 2026-12-04
last-updated: 2026-12-06
lang: en
domains: [demo, architecture, portability]
deciders: [leadership]
decision: 'The help-desk is one host-free domain/ folder (namespace Middag\Demo\Helpdesk\) that depends only on middag-io/framework and middag-io/ui and reaches storage only through repositories in domain/Persistence/; three shells (standalone, Moodle plugin local_middaghelpdesk, WordPress plugin middag-helpdesk) run that same folder from one source through an artifact built from committed lock files, with one relative-base ui build mounted through the Inertia configuration of each shell and one E2E suite; architecture tests with fixtures fail domain/ on any host, process-level, standalone-only or facade reference and on any storage access outside domain/Persistence/.'
related: [DEMO-002, FW-001, FW-002, FW-003, FW-006, FW-007, FW-008, FW-009, FW-011, FW-012, FW-013, FW-014, FW-015, FW-016, FW-017, FW-018, FW-019, FW-020, FW-021, FW-022, FW-023, FW-024, FW-025, 'middag-php-moodle:MDL-026', 'middag-php-moodle:MDL-027', 'middag-php-moodle:MDL-028', 'middag-php-wordpress:WP-010', 'middag-php-wordpress:WP-011', 'middag-php-wordpress:WP-012']
enforced_by:
  tests: [tests/Architecture/DomainIsHostFreeTest, tests/Architecture/DomainReachesStorageThroughRepositoriesTest, tests/Architecture/ShellClassesDeclaredTest, tests/Architecture/NoDomainCopyTest, tests/Architecture/ComposerNoLocalRepositoryTest, tests/Architecture/DomainAccessDeclarationsTest, tests/Build/BuildTargetArtifactTest, tests/Domain/DomainAutoloadTest, tests/Domain/DomainDiscoveryTest, tests/Domain/HelpdeskModelSlotTest, tests/Domain/SchemaParityTest, tests/Domain/TranslationCatalogueTest, tests/Domain/RecurringCommandExpressionTest, tests/Domain/RoutePrefixTest]
  docs: [docs/decisions/DEMO-001-same-app-three-targets.md, e2e/README.md]
---

# DEMO-001: Same app, three targets: one domain folder, three shells, one ui build, one E2E suite

## Context

The demo proves the framework without a host. An application built on the framework, though, runs inside Moodle, inside WordPress or alone, and the claim of FW-015 ("hosts are adapters of framework ports") is only proven when one body of application code runs in all three. A demo that exists only as a standalone app proves the standalone half and leaves the portability claim as prose.

The repository holds one app in a single `src/` tree under the namespace `Middag\Demo\Standalone\`. The tree mixes three kinds of code:

- application code that needs nothing but the framework and ui packages (models, repositories and mappers over the connection port, commands, handlers, forms, pages, controllers);
- code that is only valid when the app owns the process (the manual composition, the login with a password, SQLite, the console entry, the capture mailer, the log directory);
- code that a host would replace (login, capability check, schema install, queue receiver).

Nothing in the tree marks which is which, so a new host would copy the folder and edit it, and the copies would drift. The tree also lets controllers read Active Record models directly, which FW-013 keeps out of domain code: the domain reaches storage through repositories, and the `Model` is the infrastructure underneath them.

This record fixes where each kind of code lives, how the domain reaches storage, how the three targets load the same code without a copy, how the one ui build and the one E2E suite serve all three, and the tests that hold the boundary. DEMO-002 closes the class list of each shell and the security rules every shell follows.

## Decision

### Folder layout

```
domain/                 the app: host-free, the only place the business logic lives
shells/
  standalone/           app.php (the one StandaloneApp::create() call), public/, bin/, src/, config/, hooks/, coverage/
  moodle/               plugin root files (version.php, db/, lang/, classes/ for frankenstyle classes, src/)
  wordpress/            plugin root files (middag-helpdesk.php, src/)
ui/                     one React build for the three targets
e2e/                    one Playwright suite: core/ for the three targets, standalone/ for the standalone-only specs
bin/build-target        builds the installable artifact of one target
bin/lib/                what the build loads (the license rules the license tests share)
tests/                  Architecture/, Domain/, Build/ plus Shells/<Target>/
docs/decisions/         these records
```

There is no `src/` at the repository root. A shell never holds a file that is also in `domain/`, and `domain/` never holds a file or directory that names a shell.

### Namespaces and autoload

| Folder | Namespace | Rule |
|---|---|---|
| `domain/` | `Middag\Demo\Helpdesk\` | The name carries no target. `domain/` has no `Shell/` directory. |
| `shells/standalone/src/` | `Middag\Demo\Helpdesk\Shell\Standalone\` | The standalone shell. |
| `shells/moodle/src/` | `Middag\Demo\Helpdesk\Shell\Moodle\` | PSR-4 through the artifact's Composer autoloader; the directory discovery scans. |
| `shells/moodle/classes/` | `local_middaghelpdesk\` | Only the classes Moodle requires to be frankenstyle (scheduled and adhoc tasks, the privacy provider), autoloaded by Moodle by component name and never scanned by discovery. |
| `shells/wordpress/src/` | `Middag\Demo\Helpdesk\Shell\WordPress\` | The plugin slug and text domain are `middag-helpdesk`; option keys, hook names and capability names use `middag_helpdesk_`. |
| `tests/` | `Middag\Demo\Helpdesk\Tests\` | `autoload-dev` of the root file only. |

The PSR-4 maps are these:

- the root `composer.json` maps `Middag\Demo\Helpdesk\` to `domain/` and each `Middag\Demo\Helpdesk\Shell\<Target>\` to `shells/<target>/src/`. It serves the working tree, the tests and the standalone run from the repository;
- each `shells/<target>/composer.json` maps its own shell namespace to `src/` and `Middag\Demo\Helpdesk\` to `domain/`, the paths the artifact has. `ServiceDiscovery` reads the prefix of `<projectDir>/src` from that file (FW-022, FW-025).

A class under `Middag\Demo\Helpdesk\Shell\` or `local_middaghelpdesk\` is a shell class by name, which is what `ShellClassesDeclaredTest` and `DomainIsHostFreeTest` read.

### What lives in `domain/`

The list is closed. A new kind of file that is not in the list is a change of this record.

| Folder | Content | Framework contract |
|---|---|---|
| `domain/Entity/` | Plain entities (`EntityInterface`) for every aggregate: Ticket, Comment, Attachment, Tag, Agent, Customer, SlaPolicy. No entity extends `Model`. | FW-013 |
| `domain/Persistence/Repository/` | One repository per aggregate on the framework's `AbstractRepository`, over `ConnectionAdapterInterface`. The only persistence API that controllers, handlers, listeners, forms, pages and seeders use. A repository returns entities, lists of entities or scalars, never a `Model`, a `ModelQuery` or a builder. | FW-013, FW-017 |
| `domain/Persistence/Mapper/` | One mapper per entity on the framework's `AbstractMapper`: row (or model attributes) to entity and back. | FW-013 |
| `domain/Persistence/Model/` | The Active Record classes of the aggregates that use `Model` semantics (Ticket, Comment, Attachment, Tag, TicketTag), on one abstract `HelpdeskModel extends Middag\Framework\Persistence\Model` that uses `OwnsModelSlot`, plus their casts and global scopes. Only `domain/Persistence/` imports them, except the plugin `Kernel`'s `modelBase()`, which names the abstract `HelpdeskModel` only. Every class here carries Symfony's `#[Exclude]`. | FW-013, FW-016 |
| `domain/Persistence/HelpdeskModelSlotBinder.php` | The one service that writes the `HelpdeskModel` slot in the standalone composition (a host base kernel writes it from the plugin's Model base, see "Persistence"): `bind()` calls `HelpdeskModel::setConnection()`, `setCastResolver()` and `setEventDispatcher()` with the `ConnectionAdapterInterface`, the container and the event dispatcher it receives by injection. It carries `#[AutoconfigureTag('middag.host_entry')]`, so a module can read it by id after the compile. | FW-016, FW-022 |
| `domain/Schema/` | One class per table with `#[Table]`, `#[Column]`, `#[Key]`, `#[Index]`; the logical table name is `helpdesk_<entity>` (see "Table names"). | FW-017 |
| `domain/Command/` | Plain command classes implementing `CommandInterface`, each with a handler carrying `#[AsMessageHandler]`; `#[AsMessage(transport:)]` routing. | FW-008 |
| `domain/Schedule/` | Command classes that carry `#[RecurringCommand]`, with their handlers: `SweepSlaCommand` (cron expression, every five minutes), whose handler dispatches `EscalateSlaCommand` for each breached ticket, and `RemindStaleTicketsCommand` (fixed daily frequency). Expressions are limited to `*`, `*/n`, lists and ranges. | FW-008 |
| `domain/Event/` | Typed event objects and the listeners that react, declared with `#[AsEventListener]`. A domain listener subscribes to domain events, to the Model events of FW-013 and to `kernel.response`, and to nothing else: the event of each listener, named or inferred from the argument type, is on that list. No class in `domain/` implements `EventSubscriberInterface`. | FW-007, FW-013 |
| `domain/Hook/` | String hooks registered through the `HookManager` (services tagged `middag.hook_register`), received by injection of `HookManagerInterface`. | FW-007, FW-022 |
| `domain/Http/` | Controllers on `AbstractController`, FormRequests, `#[MapRequestPayload]`, `#[MapQueryString]` and `#[MapUploadedFile]` DTOs, resources, queries, route middleware (`RouteMiddlewareInterface`, `#[Middleware]`), controller traits over framework and ui APIs. Attachments are served only by the domain download route, from a store the web server does not serve (DEMO-002, rule 6). | FW-001, FW-002, FW-019, FW-020, FW-021 |
| `domain/Form/` | Form classes and entity sources over the repositories. | FW-003 |
| `domain/Page/` | ui contract pages, the navigation registry, shortcode handlers. | FW-009 |
| `domain/Security/` | The app's own capabilities as `CapabilityDefinitionInterface` implementations (FW-018): `helpdesk:access` and `helpdesk:supervise`. The definition is the framework interface of FW-018, not a host capability registry (class D of FW-024). | FW-018, FW-020 |
| `domain/Notification/` | Mail and webhook notifiers over `Symfony\Component\Mailer\MailerInterface` and `Symfony\Contracts\HttpClient\HttpClientInterface`. The new-ticket mail runs off the request: the `TicketCreated` listener sends `MailNewTicketCommand` to the `async` transport, and its handler writes the summary and mails, so a failing mail transport goes through the retries and the failure transport and never fails the ticket creation. Secrets (webhook URL and HMAC secret) reach a notifier through `ConfigResolverInterface`, never as a literal or a container parameter. | FW-023, FW-015 |
| `domain/Seed/` | Seeders of sample tickets, comments, customers, agents and SLA policies, written over the repositories. They create no login and hold no password. | FW-013 |
| `domain/translations/` | `helpdesk.<locale>.php`, one catalogue per locale (see "Translations"). | FW-023 |
| `domain/HelpdeskModule.php` | The one `AbstractModule` of the domain (see "Discovery"). | FW-022, FW-025 |

Every PHP file under `domain/` declares symbols only (a class, interface, trait or enum), except `domain/translations/*.php`, which return an array. No file under `domain/` declares a static property or a function-static variable.

### Persistence

The domain follows FW-013 as written. `domain/Persistence/` is the infrastructure layer of the domain; everything else in `domain/` reaches storage only through `domain/Persistence/Repository/`.

- **Two repository shapes, one API.** Agent, Customer and SlaPolicy have no model: their repositories run `QueryBuilder` queries through `AbstractRepository::query()` and hydrate entities through their mapper. Ticket, Comment, Attachment and Tag have a model in `domain/Persistence/Model/`: their repositories read and write through it and return entities built by their mapper from the model attributes. Callers see the same repository API for both shapes.
- **Model semantics run inside the repositories.** The models carry `$fillable` and `$hidden`; Ticket carries a global scope declared with `#[ScopedBy]`; a `#[AsEventListener]` on the FW-013 `Saving` event, in `domain/Persistence/`, cancels an invalid save of any `HelpdeskModel` (`$event->model instanceof HelpdeskModel`); a `CastsAttributes` cast reads and writes several columns, and `TrimmedStringCast` follows the same interface; `TicketRepository` branches one base query with `clone()`, returns relations it loaded as entity data, and the ticket page carries a loaded relation in an Inertia prop.
- **What a page shows.** A repository returns entities, so `$hidden` on a model does not filter a page: every Inertia prop and API payload is built by a resource with an explicit field list. A global scope (`#[ScopedBy]`) carries no access rule, because the query-builder repositories do not run it; access is the route's `#[Auth]`.
- **The `HelpdeskModel` slot.** `HelpdeskModel` declares no static member of its own: its slot is the seven members of the framework trait `OwnsModelSlot`, which FW-016 lists. The slot is a boot slot (kind A of FW-016), so the composition of each target writes it. In the standalone composition the shell module's `boot()` resolves `Middag\Demo\Helpdesk\Persistence\HelpdeskModelSlotBinder` and calls `bind()`, which calls `HelpdeskModel::setConnection()` with the target's `ConnectionAdapterInterface`, `HelpdeskModel::setCastResolver()` with the compiled container and `HelpdeskModel::setEventDispatcher()` with the framework event dispatcher (FW-012, "After the compile", step 3; FW-013, "Transport"); the shell module is last in the module list, and no `boot()` or hook registration reads a model before it. In Moodle and WordPress the plugin `Kernel` names `HelpdeskModel` as its Model base, and the adapter's base kernel makes the same three calls at the first boot, before any module boots (MDL-026, WP-011). The binder is host-free and exists once; no shell imports a model, except the plugin `Kernel`'s `modelBase()`, which names the abstract `HelpdeskModel` only. The demo writes nothing to the default `Model` slot, which holds what the kernel set (FW-013). Only tests call `HelpdeskModel::resetSlot()`.
- **No second definition.** Each aggregate has one entity, one mapper and one repository, all in `domain/`. No shell holds a persistence class of a domain aggregate, and no shell imports `domain/Persistence/Model/`.
- **Seeders and forms.** Seeders, forms and entity sources write and read through repositories. A seeder that needs a model event or scope gets it through the repository that runs the model.

`DomainReachesStorageThroughRepositoriesTest` holds these rules (see "Tests that prove it").

### Table names

- The logical name of a table is the entity in the plural, with no prefix (`tickets`, `sla_policies`): each host gives the table its namespace. It is the only table name `domain/` writes: in `#[Table]`, in a model's `$table` and in the `table()` of a repository.
- The adapter's dialect turns the logical name into the physical one (FW-017); the shell never writes a prefix in a query:
  - standalone: the physical name equals the logical one (`tickets`), in the shell's own SQLite file; the migration runner renames the `helpdesk_<entity>` tables of a file from demo 2.0.0-rc.3 or earlier before it installs (version 2026120700), and refuses a file that holds both names, whose rows it could not merge;
  - Moodle: the dialect of `middag-io/moodle` 2.0.0-rc.17 or later puts the plugin's table prefix `local_middaghelpdesk_` before the logical name, inside Moodle's `{table}` form, so the table is `{local_middaghelpdesk_tickets}`, frankenstyle (`mdl_local_middaghelpdesk_tickets` on a default site);
  - WordPress: `$wpdb->prefix` followed by the plugin's table prefix `middag_helpdesk_` and the logical name, so the table is `wp_middag_helpdesk_tickets` on a default site.
- The Moodle shell supports Moodle 4.5 or later, where a table name may have 53 characters. The longest name is `local_middaghelpdesk_sla_policies` (33 characters), and no column name has more than 30 characters, a bound the demo sets for itself (Moodle 4.5 allows 63).
- The queue table of the standalone Doctrine transport and the `standalone_users` table belong to the standalone shell, and the Messenger failure tables `local_middaghelpdesk_failed` and `middag_helpdesk_messenger_failures` (the name WP-010 gives it) to the host shells (DEMO-002).

### Personal data

- The domain keeps the id of the site user behind each row a person wrote or is answerable for, so a host's privacy request finds them (Moodle's privacy API, through the adapter's provider, MDL-009; WordPress's personal data tools, by email, through the adapter's `PrivacyRegistrar` and the shell's `HelpdeskPersonalData`, DEMO-002):
  - `tickets.user_id`: who opened the ticket; the controllers pass `AuthenticatorInterface::id()` into `CreateTicketCommand`;
  - `tickets.assignee_user_id`: the user of the assigned agent (`agents.user_id`), copied when `agent_id` changes. It records who was answerable at assignment time: a later change of `agents.user_id` does not rewrite older tickets;
  - `comments.user_id`: who wrote the comment, from `AddCommentCommand`;
  - `attachments.user_id`: who uploaded the file;
  - `agents.user_id`: the site user who works as the agent, 0 for none.
- 0 is no user. The user ids never reach JSON: each entity lists them in `HIDDEN`, each model in `$hidden`.
- Export gives the user the tickets they opened and the comments they wrote, whole. A ticket the user was answerable for is exported without its subject or description, which are the opener's data, with its id, ref, status, dates and the responsible flag. Their uploads, their linked agent and their failed messages are exported too.
- Delete keeps each row in place, so the conversation of the other users keeps its order and context, as Moodle's forums do:
  - a comment loses its user, author name and body and gets `deleted_at`;
  - a ticket the user opened loses its opener, its description, the tags its opener typed (column and pivot), and its subject, which becomes `[deleted]`; a tag no other ticket carries goes, and a tag another ticket carries stays;
  - the responsible and the agent link go to 0; the assigned agent stays, but its name becomes `[deleted]` and its email goes, since they were the user's identity;
  - the user's rows of the Messenger failure table go (on WordPress, the adapter's `middag_helpdesk_messenger_failures`, where only an integer id above zero names a user). A row keeps the envelope of a message that failed for good: its body is the command's payload, and the domain's asynchronous commands are the escalation, whose payload is a ticket id, a priority and a reason, and the new-ticket mail (`MailNewTicketCommand`), whose payload is a ticket id; neither holds personal data. Its headers carry the id of the user the message ran as, in the last `user-context` stamp, when whoever dispatched it put a `UserContextStamp` on it, and the ids of earlier stamps; every user a stamp names is tied to the row, which is exported to and deleted for each of them. An id is read as the adapter reads it: an integer above zero or a decimal string that fits a PHP integer. The bus stamps who is acting when it sends: an escalation that TicketHooks sends while a user opens a high or urgent ticket names that user, so its row is that user's and is exported to and deleted for them; the SLA sweep runs as system work and stamps no user, so its rows belong to no user. Neither carries personal data in its body (`EscalationTest::anEscalationSentWhileAUserActsCarriesThatUser`, `theSweepSendsItsEscalationsWithNoUser`). The other rows stay, so one user's request does not empty the retry backlog of the others;
  - an upload goes, the row and its file, and so does the summary file of each ticket the user opened (`tickets/<id>/summary.txt`, which quotes the subject), after the other changes commit.
- No row the domain writes on its own quotes personal text: the SLA monitor's comment names the ticket by its id, not by its subject.
- The new-ticket mail goes to the help desk's own mailbox outside the site. The provider declares it as an external location.
- `customers` carry a name and an email but no site user id. The provider declares them in its metadata, and no request reaches them by user. An agent's name and email are reached through its `user_id`.

### Translations

- `domain/translations/helpdesk.<locale>.php` is the one catalogue source. Its ids match `^[a-z][a-z0-9_]*$`, so Moodle accepts them as string ids. Domain code translates through `Symfony\Contracts\Translation\TranslatorInterface` and passes the translation domain `helpdesk`.
- Standalone: the shell module's `build()` adds a `PhpFileLoader` under the format `php` to Symfony's `Translator` and each catalogue file as a resource in domain `helpdesk` (FW-023, "Standalone default", builds the translator with an `XliffFileLoader` only).
- Moodle and WordPress: `bin/build-target` writes `lang/<locale>/local_middaghelpdesk.php` (Moodle, with the host strings of `shells/moodle/strings/<locale>.php`) and `languages/middag-helpdesk-<locale>.po` and `.mo` (WordPress) from the catalogue. They are build outputs, never committed and never hand-written. The host translator reads them through the host component, and each host shell's `HelpdeskDomainTranslator` passes the domain `helpdesk` to that component (`local_middaghelpdesk`, the `middag-helpdesk` text domain), which the adapter translators would not read by that name (MDL-028, WP-012).

### Controllers and access

A controller stays in `domain/` whenever the framework base class is enough: it extends `AbstractController`, reaches the user only through the authenticator port (FW-020), declares access only with `#[Auth]`, reaches data only through repositories, and renders only through ui builders. Routes carry a path relative to a shell-owned prefix (`/tickets`, never `/local/middaghelpdesk/tickets`).

Every route of `domain/` that is not on the public list names at least one domain capability: `helpdesk:access` for the ticket, customer, attachment, dashboard and API routes, and `helpdesk:supervise` for the agent panel and the parity page. A capability is named by its key. The public list of the domain is one route and method: `help.index` (GET). `#[Csrf(disabled: true)]` and `#[Cors]` appear nowhere in `domain/`, and no `#[Auth]` in `domain/` sets a scope (`context`, `instanceId`). DEMO-002 states the checks (`DomainAccessDeclarationsTest`, built on `RouteAccessReport`).

Inside an action, "may this user do X" has one mechanism: the class receives `CapabilityCheckerInterface` by injection and calls `isGranted()` with a `CapabilityRequirement` for a domain capability key (FW-020, FW-018), which every target answers through its own checker; a feature is shown or accepted only when the answer is true, so an unknown key fails closed. A feature that changes state is also its own route with its own `#[Auth]`. Reading `AuthenticatorInterface::user()['capabilities']` is refused (see "The architecture tests"), because only the standalone authenticator carries that key. Because every one of these is a framework contract, the same controller class answers in the three hosts, and the host-specific part (who is logged in, which host capability grants the domain capability, where the app is mounted) is bound by the shell.

### What each shell owns

Each concern below is a shell's. DEMO-002 names the classes and files that carry it.

| Concern | `shells/standalone` | `shells/moodle` and `shells/wordpress` |
|---|---|---|
| HTTP entry and composition | `app.php` holds the one `StandaloneApp::create()` call with the options of FW-025; `public/index.php`, `bin/console` and `bin/debug.php` require it. | The plugin `Kernel` of the shell, over the adapter's base kernel, one per plugin (FW-015, FW-016; MDL-026, WP-011). The entry files, the callbacks and the tasks call its static methods; the callbacks outside the kernel are the closed tables of DEMO-002, each gated or of kind "system". |
| Authentication and login | The login controller, the login form, the user entity and repository with a password hash, over the framework's `SessionAuthenticator`. | The host's login screen and user; the adapter's authenticator. |
| Capability mapping | The identity: the session holds domain capability keys. | A map from each domain capability to the plugin's own host capability (DEMO-002). |
| Host schema | `DemoMigrationRunner` over SQLite from the `#[Table]` descriptors. | Moodle: `db/install.xml` and `db/upgrade.php` from the descriptors. WordPress: the adapter's `WpSchemaUpgrader` over the descriptors, on activation and, on `plugins_loaded`, when the stored schema version is lower than the plugin's (WP-012). |
| Queue receiver | The composition's durable Doctrine transport, drained by `messenger:consume`. | The adapter's host transport and receiver (FW-008): an adhoc task in Moodle, an Action Scheduler action in WordPress. |
| Scheduler projection | The composition's `scheduler_default` transport. | Moodle: a task row in `db/tasks.php` and a scheduled task class per recurring command (MDL-027). WordPress: projected by the adapter (WP-010), a cron expression on an Action Scheduler recurring action and a fixed frequency on WP-Cron; Action Scheduler is a plugin of the site, a `suggest` of the shell's `composer.json` and never in its `vendor/`, and without it the activation stops with the adapter's message, which names `SweepSlaCommand`. |
| Plugin identity | `composer.json`. | Moodle: `version.php`, the plugin name string, the privacy provider. WordPress: the plugin header, `uninstall.php`. |
| ui configuration | The `inertia` option of `StandaloneApp::create()` (see "One ui build"). | The `InertiaConfiguration` the shell gives the adapter: `MoodleBootstrap::registerInertia()` (MDL-026), on WordPress a definition of `Kernel::services()`, the hand-over WP-011 names. |
| Translations | Catalogue resources added by the shell module. | Language files generated by the build; the domain `helpdesk` mapped to the host component. |

A shell class does not hold business logic: it binds a port, mounts a prefix, maps a capability, projects a schedule, writes a boot slot or configures the ui mount.

### Loading the domain without a copy

The repository has one source of the domain, at `domain/`.

- The root `composer.json` requires `middag-io/framework`, `middag-io/ui` and the standalone runtime packages in `require`, and `middag-io/moodle` and `middag-io/wordpress` in `require-dev`. Each `shells/<target>/composer.json` requires only what its artifact runs: the framework, the ui package and, for a host, its own adapter. The standalone file requires `doctrine/dbal`, `symfony/console`, `symfony/doctrine-messenger`, `symfony/dotenv` and `symfony/password-hasher` in `require`. Every `composer.json` and every `composer.lock` is committed. Every package in a `shells/<target>/composer.lock` has the version the root `composer.lock` has for it, so the unit tests and the artifacts run the same code.
- No `composer.json` has a `repositories` key, and every one has `minimum-stability: stable`. A pre-release of a package is allowed only by a root constraint that names that package with a pre-release version, so transitive dependencies resolve stable. No constraint starts with `dev-` or carries a stability flag (`@dev`, `@alpha`, `@beta`, `@RC`).
- `bin/build-target <standalone|moodle|wordpress>` builds the installable artifact into a clean staging directory:
  1. copy the tracked files (`git ls-files`) of the shell folder to the artifact root, minus the deny-list: `.env*`, `var/`, `auth.json`, `*.sqlite`, `tests/`, every file that DEMO-002 marks "Shipped: no" (test-user seeders, seed commands, the fault controller, `bin/debug.php`), and any symlink (for Moodle and WordPress the artifact root is the plugin root, so `version.php` or the plugin header sits where the host expects it);
  2. copy the tracked files of `domain/` to `<artifact>/domain/` byte for byte, except `domain/Seed/`, which is not shipped; copy `ui/dist/`; for Moodle and WordPress, write the language files of "Translations";
  3. keep the shell's `composer.json` and `composer.lock` unchanged;
  4. run `composer install --no-dev --no-scripts --no-plugins --prefer-dist --classmap-authoritative` with an empty `COMPOSER_HOME`, so no global configuration adds a repository; a missing lock, or a lock that does not match its `composer.json`, fails the build; then run `composer audit --locked`;
  5. remove `vendor/bin`, and zip the staging directory (the Moodle zip has the top folder `middaghelpdesk`, the WordPress zip `middag-helpdesk`).
- The copy in step 2 exists only inside the staging directory and the zip. It is a build output and is never committed. `NoDomainCopyTest` holds the repository side and `BuildTargetArtifactTest` the artifact side.
- The vendor directory of an artifact is not prefixed (FW-011 makes prefixing a plugin decision; see "Deliberate exceptions").
- The E2E suite of a host runs against the built zip installed in that host (a real Moodle, a real WordPress). It never runs against the working tree. The `e2e/core/` specs of the standalone target run against the standalone artifact; the `e2e/standalone/` specs run against the working tree through the root autoload, which also holds the harness proofs the artifact does not ship. Both run the same `app.php`. Test users and sample data come from the seed commands of the working tree, which the artifacts do not carry: for the standalone artifact the E2E job runs `bin/console seed:demo` of the working tree against the database of the artifact.

### One ui build

- `ui/` builds once with Vite into `ui/dist/` with `base: './'` and a manifest (`.vite/manifest.json`), so every chunk and asset is imported relative to the file that imports it. The bundle holds no absolute URL, no host path and no element id.
- The entry mounts on the first element that carries the attribute `data-middag-helpdesk-app` and passes that element's id to the Inertia client. The id itself comes from the server.
- Each shell supplies one immutable `InertiaConfiguration` (FW-016, FW-006): the manifest path as the bundle path, so the asset version follows the build; the shell's mount id (a plain HTML id); and an HTML bootstrap closure that renders the mount element with that id and the `data-middag-helpdesk-app` attribute and the entry script and stylesheet URLs read from the manifest under the shell's asset base URL (`build/` under the standalone public directory, read under the request's base path, the plugin directory URL in a host, built when the page renders). The framework's `InertiaRequestListener` writes it on the main request of the serving plugin only, and no shell calls an Inertia static seam. The standalone shell passes it as the `inertia` option (FW-025), the Moodle shell through `MoodleBootstrap::registerInertia()` (MDL-026) and the WordPress shell as a definition of its `Kernel` (WP-011).
- Page data carries no asset URL and no mount id. The ui keys are the camelCase wire keys of the ui package.
- The ui sends the page's `csrfToken` prop as the `X-CSRF-Token` header on every Inertia request it makes. The token is the same on every target, but the `XSRF-TOKEN` cookie the axios client echoes is not: WordPress writes no such cookie (its adapter removes it, so two plugins on one site do not overwrite each other's token), so the header from the prop is the one channel every host's verifier reads.
- `bin/build-target` copies the same `ui/dist/` into each artifact, and `BuildTargetArtifactTest` checks that the three bundles have the same hash and that no file of the bundle holds a path starting with `/build/`, `/local/` or `/wp-content/`.

### Discovery

`HelpdeskModule` extends the framework `AbstractModule` and lives at `domain/HelpdeskModule.php`, so the directory of the module class is `domain/`. Each shell lists it in the closed module list of its composition, followed by the shell's own module (DEMO-002).

- **Standalone.** `StandaloneApp::create(projectDir: <shell root>, modules: [HelpdeskModule::class, HelpdeskStandaloneModule::class], ...)` in `app.php`, where the shell root is `shells/standalone` in the repository and the artifact root in the zip. `ServiceDiscovery` scans `projectDir/src` first and then the directory of each module class, once: the single discovery point of FW-025.
- **Moodle and WordPress.** The plugin `Kernel` over the adapter's base kernel is the composition root (DEMO-002). The build runs the framework's `ServiceDiscovery` over the directory of `HelpdeskModule` and of the shell module, then the module loader with `HelpdeskModule` before the shell module (FW-022): the Moodle `Bootstrap` in the order of MDL-026, with `sourceDirectory: 'domain'` for the domain; the WordPress base kernel in the order of WP-011, over the module rows of `moduleDirectories()`, with `sourceDirectory: 'domain'` and the same exclude for the domain; WP-011 finds the modules by that discovery, so `HelpdeskModule` carries no `#[Exclude]`. `KernelPasses::register()` runs last before the compile, and the dump lands in the host's cache directory outside the plugin folder (`$CFG->localcachedir`; on WordPress the adapter's cache directory under uploads, or `WpPluginOptions::$containerDirectory`). The scan, the tags (`controller.service_arguments`, `routing.controller`, `messenger.message_handler`, `kernel.event_listener`, `middag.recurring_command`, `middag.hook_register`) and the compile are the framework's.
- **What is not a service.** The default exclude of FW-022 skips `Entity/` and `Dto/` at any depth. The models, casts and scopes of `domain/Persistence/Model/`, the events, DTOs and resources outside a `Dto/` folder, the `#[Table]` descriptors and the seeders carry `#[Exclude]`, because the standalone composition uses the default exclude only (FW-025). `HelpdeskModule` does not: the standalone and Moodle compositions list it and drop its unused definition at the compile. Commands need no marker: `CommandInterface` is autoconfigured as not a service (FW-008). No class under `domain/Command/` or `domain/Schedule/` carries `#[Exclude]`, because an excluded class is not scheduled. The Moodle root and the WordPress module row of `domain/` pass an exclude that adds `Persistence/Model`, `Schema` and `Seed` to the default. `DomainDiscoveryTest` compiles the container of each composition and fails on any definition whose class sits in `domain/Persistence/Model/`, `domain/Entity/`, `domain/Schema/` or `domain/Seed/`.
- `HelpdeskModule` registers no listener, no route and no slot by hand, and writes no static state. It declares the module's dependency list and nothing else that a shell does.

### The architecture tests

`tests/Architecture/DomainIsHostFreeTest` reads every PHP file under `domain/` with `nikic/php-parser`. Its token list is closed and stated here; each entry has a fixture under `tests/Architecture/Fixtures/Domain/` that must make the test fail.

- **Allowed names.** A `use`, a fully qualified name or a class reference must be in `Middag\Framework\`, `Middag\Ui\`, `Symfony\Component\`, `Symfony\Contracts\`, `Psr\`, `Middag\Demo\Helpdesk\` (never `Middag\Demo\Helpdesk\Shell\`) or a class internal to PHP.
- **Refused inside the allowed names.**
  - framework: `Middag\Framework\Runtime\`, `Middag\Framework\Kernel\Facade\`, any class that implements `FacadeInterface`, `Middag\Framework\Http\Security\AccessGate`, and the classes whose short name is `SessionAuthenticator`, `SessionCapabilityChecker`, `SymfonyCsrfTokenVerifier`, `PdoConnectionAdapter` or `RouteAccessListener`;
  - Symfony: `Symfony\Component\PasswordHasher\`, `Symfony\Component\Console\`, `Symfony\Component\Dotenv\`, `Symfony\Component\HttpClient\` (the port is `Symfony\Contracts\HttpClient\`), `Symfony\Component\Security\`, `Symfony\Component\HttpFoundation\Session\Storage\`, `Symfony\Component\Process\`, `Symfony\Component\Messenger\Bridge\`, `Symfony\Component\Mailer\Transport\`, and the classes directly under `Symfony\Component\DependencyInjection\` whose short name starts with `Container`.
- **Refused calls.** `getService()`; a call to a method named `isRequestValid`, `login` or `logout` on any receiver; a call to a method named `isGranted` on any receiver other than a property or parameter declared with the type `CapabilityCheckerInterface`; any function that is neither internal to PHP nor declared by a package of the allowed names or in `domain/` (this catches `get_string`, `require_login`, `has_capability`, `add_action`, `wp_*`); and these internal functions: `getenv`, `putenv`, `header`, `header_remove`, `setcookie`, `setrawcookie`, `session_*`, `curl_*`, `fsockopen`, `pfsockopen`, `stream_socket_client`, `mail`, `exec`, `shell_exec`, `system`, `passthru`, `proc_open`, `popen`, `unserialize`, `password_*`, `crypt`, `call_user_func`, `call_user_func_array`, `constant`, `defined`, `function_exists`, `class_exists`, `socket_*`, `pcntl_exec`, `mb_send_mail`, `ini_set`, `spl_autoload_register`, `register_shutdown_function`; and `file_get_contents`, `fopen` or `copy` on a string literal that starts with `http://`, `https://`, `ftp://`, `php://`, `phar://` or `data:`.
- **Refused constructs.** `eval`, the backtick operator, `exit`, `die`, `global`, `$GLOBALS`, every superglobal (`$_SESSION`, `$_GET`, `$_POST`, `$_COOKIE`, `$_SERVER`, `$_FILES`, `$_ENV`, `$_REQUEST`), a variable function call, a variable static or method name, `new` on a variable, a static property or function-static variable, and `require` or `include` of any path.
- **Refused constants.** Any global constant that PHP itself does not define (those that `get_defined_constants(true)` lists in the `user` group, or that are unknown to the test process), which catches `ABSPATH`, `WPINC`, `WP_DEBUG`, `WP_CONTENT_DIR`, `MOODLE_INTERNAL` and `CLI_SCRIPT`.
- **Refused strings.** A string literal equal to a refused function, class or constant name of this list, or starting with `wp_`, `WP_`, `core\`, `local_middag` or `moodle_`; and the string `capabilities` used as an array key or offset, so no domain code reads the capability list of `AuthenticatorInterface::user()`.
- **File shape.** A file under `domain/` that declares no symbol fails, except `domain/translations/*.php`, which must return an array literal.

`tests/Architecture/DomainReachesStorageThroughRepositoriesTest` fails when:

- a file under `domain/` outside `domain/Persistence/Repository/`, `domain/Persistence/Model/`, `domain/Persistence/Mapper/` and the `HelpdeskModelSlotBinder` class references `Middag\Framework\Persistence\Model`, `ModelQuery`, a class under `Middag\Framework\Persistence\Query\` or `Middag\Framework\Database\`, or a class under `Middag\Demo\Helpdesk\Persistence\Model\`; the schema attributes used in `domain/Schema/` are the one other exception;
- a file anywhere under `domain/` references `\PDO` or a class under `Doctrine\DBAL\`: storage goes through the framework connection adapter;
- a class under `domain/Entity/` extends `Model`, or a class anywhere in `domain/` outside `domain/Persistence/Model/` extends `Model`;
- a class under `domain/Persistence/Model/` lacks `#[Exclude]`;
- a file under `shells/` references a class under `Middag\Demo\Helpdesk\Persistence\Model\`;
- a public method of a repository declares a return type that is a `Model`, a `ModelQuery` or a builder;
- a class outside `domain/Seed/` references a class of `domain/Seed/`.

`ShellClassesDeclaredTest`, `NoDomainCopyTest` and the security tests of DEMO-002 cover `shells/*`.

## Symfony/Laravel reference

**Symfony.** A reusable unit of application behaviour is a bundle: `Symfony\Component\HttpKernel\Bundle\Bundle` (`http-kernel/Bundle/Bundle.php`; 7.4.25: `build()` `:54`, `getContainerExtension()` `:63`, `getPath()` `:99`; 8.1.13: `getContainerExtension()` `:33`, `getPath()` `:65`, no `build()` in this class) and `AbstractBundle` (`http-kernel/Bundle/AbstractBundle.php`; 7.4.25: class `:26`, `getContainerExtension()` `:42`, `getPath()` `:51`; 8.1.13: class `:22`, `getContainerExtension()` `:24`, `getPath()` `:29`). The application's own code lives in `src/` and is registered by `FileLoader::registerClasses()` (`dependency-injection/Loader/FileLoader.php`, 7.4.25 `:120`, 8.1.13 `:128`) over a prototype definition with an exclude list,, which is what an application's `resource: '../src/'` service declaration does. A bundle registers its services through an extension and brings its own directory. The domain folder plays the part of a bundle: it holds the behaviour, is registered through a module class (`HelpdeskModule`, the module name of FW-022 for a bundle) and is scanned through the same `registerClasses()`. The shell plays the part of the application and its front controller: it owns the kernel, the environment and the entry point.

**Laravel.** A package ships behaviour and a service provider that tells the host app where its parts are: `Illuminate\Support\ServiceProvider` (laravel/framework 13.45.0, `Support/ServiceProvider.php`) offers `loadRoutesFrom()` (`:198`), `loadViewsFrom()` (`:212`), `loadTranslationsFrom()` (`:251`), `loadMigrationsFrom()` (`:277`) and `publishes()` (`:342`), and `Illuminate\Foundation\PackageManifest` (`Foundation/PackageManifest.php:10`, `providers()` `:67`, `build()` `:120`) with `package:discover` (`Foundation/Console/PackageDiscoverCommand.php:11`, `handle()` `:33`) discovers providers from installed packages. The package carries its routes, translations and migrations in its own folder and the app only points at them. The `domain/` folder carries its routes (`#[Route]`), translations (`domain/translations/`) and schema (`domain/Schema/`) in the same way, and each shell points at them through the module registration instead of a provider. Laravel's `Illuminate\Foundation\Vite` helper (`Foundation/Vite.php:12`) reads the Vite manifest (`manifest()` `:968`, `manifestPath()` `:989`) and emits the entry tags (`__invoke()` `:384`) under a build directory the application sets (`useBuildDirectory()` `:261`), which is the role of the HTML bootstrap closure here; the relative `base: './'` is Vite's own option and has no Laravel counterpart.

Neither framework asks the reusable unit to copy its files into the app. Both ship the unit as a package that the app's autoloader reaches. The artifact built by `bin/build-target` has the same effect for a host that has no application autoloader of its own: the plugin zip carries `domain/` and a production `vendor/` installed from a lock, and the plugin's autoloader reaches both.

## Deliberate exceptions

- **Controllers in `domain/`.** FW-002 and FW-014 let a controller choose its base class. The domain keeps its controllers because the framework base is enough for them (see "Controllers and access"). This differs from a layout where each host writes its own controller and only a service layer is shared. A controller sits in a shell, and is listed in DEMO-002, only when it needs something the base class does not give: the login controller (the host owns login), the fault and coverage controllers (proofs of the standalone harness).
- **Standalone-only code in `shells/standalone`.** The password-bearing user, SQLite, the console, the log directory and the capture mail transport are valid only where the app owns the process. They stay out of `domain/` even though the framework supports them, because the Moodle and WordPress hosts have their own user, database, cron, log destination and mailer.
- **Shell folders under their own license terms.** The repository root is Apache-2.0; `shells/moodle` and `shells/wordpress` are under the GPL terms that the Moodle and WordPress plugin directories require. The license follows the folder, so a folder boundary is also a license boundary. The license texts are outside this record.
- **Frankenstyle names in the Moodle shell.** `local_middaghelpdesk\` is not the domain naming scheme. Moodle requires it for classes it loads by component name, so it stays inside `shells/moodle/classes/`, which discovery never scans.
- **Build-time copy.** The artifact holds a copy of `domain/` without `domain/Seed/`. It is not a copy in the repository: it is a build output, compared file by file with the one source by `BuildTargetArtifactTest::domainIsByteIdentical`, and it is the object the host E2E runs against.
- **Unprefixed vendor.** The artifact ships `vendor/` without namespace prefixing. FW-011 makes prefixing a plugin decision, and the demo keeps the framework and Symfony packages as they are published so the artifact shows the plain dependency tree. In Moodle and WordPress another framework-based plugin on the site loads the same unprefixed classes in the same process. Each plugin boots its own kernel and keeps its own container and slots (FW-016, MDL-026, WP-011), and the site runs one version of the `middag-io` libraries and one minor of the compared `symfony/*` packages: the adapter's base kernel runs the framework's `LibraryVersionGuard` at boot and reports a mix to administrators only (the Moodle Check API, the WordPress `admin_notices`), and keeps running on the loaded classes (FW-016). The standalone app owns its process, so no second plugin shares it.
- **Sample data is not shipped.** `domain/Seed/` is part of the domain source and is excluded from every artifact, so an installed plugin or standalone app never creates demo records or logins. The E2E jobs seed from the working tree.

## Tests that prove it

Tests under `tests/Architecture/`, `tests/Domain/` and `tests/Build/` run on plain PHPUnit. The per-composition parts of `DomainDiscoveryTest` and `HelpdeskModelSlotTest` run in the runtime of their target: plain PHPUnit for the standalone composition, the Moodle PHPUnit of the E2E image against the installed artifact, and the WordPress test bootstrap against the installed artifact.

| Clause | Test | State |
|---|---|---|
| `domain/` uses only the allowed names and none of the refused names, calls, constructs, constants or strings | `tests/Architecture/DomainIsHostFreeTest` (`domainImportsOnlyAllowedNamespaces`, `domainUsesNoRefusedFrameworkOrSymfonyClass`, `domainUsesNoFacade`, `domainCallsNoRefusedFunction`, `domainUsesNoRefusedConstruct`, `domainUsesNoHostConstant`, `domainHoldsNoRefusedString`, `domainFilesDeclareSymbolsOnly`) | coded |
| Each refused entry has a fixture that makes the test fail: one fixture file per category, and one generated fixture per refused internal function and refused method name read from this list | `tests/Architecture/DomainIsHostFreeTest` (`everyRefusedEntryFixtureFails`, `everyRefusedCallNameFixtureFails`) | coded |
| Storage is reached only through `domain/Persistence/Repository/`; no entity extends `Model`; models carry `#[Exclude]`; no shell imports a model, except the plugin `Kernel`'s `modelBase()`, which names the abstract `HelpdeskModel` only (the test accepts only that reference, in the two host `Kernel`s); repositories return no model or builder; only seeds reference seeds | `tests/Architecture/DomainReachesStorageThroughRepositoriesTest` (`theDomainAndTheShellsKeepTheBoundary`, `domainFixturesFail`, `shellFixturesFail`, `aHostKernelMayNameTheModelBase`, `onlyTheSlotBinderMayReachTheConnectionOutsideTheStorageFolders`) | coded |
| Every class under `shells/*` is declared in the DEMO-002 tables | `tests/Architecture/ShellClassesDeclaredTest` | coded |
| No class under `shells/*` has the short name of a class under `domain/`; no `shells/` PHP file has the token stream of a `domain/` file once namespace, `use` lines, comments and whitespace are removed; no `shells/*/domain` directory and no symlink into `domain/` exist | `tests/Architecture/NoDomainCopyTest` | coded |
| No `composer.json` has a `repositories` key, a `minimum-stability` below `stable`, a `dev-` constraint or a stability flag; no `composer.lock` entry has `dist.type` `path`, a local or `file://` source URL or a `dev-` version; every lock is in sync with its `composer.json`; every package of a shell lock has the version of the root lock | `tests/Architecture/ComposerNoLocalRepositoryTest` (`shellLocksAgreeWithTheRootLock`) | coded |
| The domain namespace is `Middag\Demo\Helpdesk\`, the PSR-4 maps of the root and shell files are the stated ones, and PSR-4 resolves every class under `domain/` | `tests/Domain/DomainAutoloadTest` | coded |
| Each artifact holds `domain/` byte for byte minus `domain/Seed/`, the ui build and a no-dev `vendor/`: `vendor/composer/installed.json` has `dev: false` and an empty `dev-package-names`; `phpunit/phpunit` and `filp/whoops` are absent, and `symfony/var-dumper` ships only as the runtime requirement of `symfony/error-handler` (which `symfony/http-kernel` requires), never as a direct dependency; no `.env*`, `var/`, `auth.json`, `*.sqlite`, `vendor/bin`, symlink or non-shipped seeder | `tests/Build/BuildTargetArtifactTest` (`standalone`, `moodle`, `wordpress`, `domainIsByteIdentical`, `noDevPackages`, `noLocalFiles`, `seedersAreNotShipped`) | coded |
| The Moodle and WordPress artifacts hold no `doctrine/dbal`, no `symfony/password-hasher` caller and no `standalone_users` table | `tests/Build/BuildTargetArtifactTest` (`hostArtifactsHoldNoStandaloneOnlyPackage`) | coded |
| Two builds of one commit give the same `vendor/composer/installed.json`; a missing or stale lock fails the build | `tests/Build/BuildTargetArtifactTest` (`buildIsReproducible`, `staleLockFailsTheBuild`) | coded |
| The three ui bundles have the same hash | `tests/Build/BuildTargetArtifactTest` (`uiBundleIsIdentical`) | coded |
| The ui bundle holds no absolute `/build/`, `/local/` or `/wp-content/` path, and `bin/build-target` fails on a bundle that does | `tests/Build/BuildTargetArtifactTest` (`uiBundleHasNoAbsolutePath`) | coded |
| The Moodle zip has `version.php` at the plugin root and the WordPress zip has the plugin header, both beside `domain/` | `tests/Build/BuildTargetMoodleArtifactTest` (`theShellSitsAtThePluginRootWithTheDomainAndTheUiBuild`), `tests/Build/BuildTargetWordPressArtifactTest` (`hostMetadataAtPluginRoot`) | coded |
| `HelpdeskModule` is the only entry that registers the domain; discovery registers its controllers, handlers, listeners, recurring commands and hooks; the container of each composition compiles; no definition has a class in `domain/Persistence/Model/`, `domain/Entity/`, `domain/Schema/` or `domain/Seed/` | `tests/Domain/DomainDiscoveryTest` (`theDomainCompilesInEveryComposition`, `nonServicesAreExcluded`) | coded |
| `RecurringCommandCatalog::all()` lists `SweepSlaCommand` and `RemindStaleTicketsCommand` in every composition, and no class under `domain/Command/` or `domain/Schedule/` carries `#[Exclude]` | `tests/Domain/DomainDiscoveryTest` (`bothSchedulesAreCatalogued`), `tests/Shells/Moodle/DomainCompositionTest` (`testBothSchedulesAreCatalogued`), `tests/Shells/WordPress/DomainCompositionTest` (`bothSchedulesAreCatalogued`) | coded |
| After boot, `HelpdeskModel` resolves the target's connection, cast resolver and dispatcher: through the one domain binder, which the standalone module's `boot()` calls, and through the host base kernel, which reads the Model base of the plugin `Kernel`; the demo writes nothing to the default `Model` slot: it holds what the kernel set and no connection of the demo | `tests/Domain/HelpdeskModelSlotTest` (standalone), `tests/Shells/Moodle/DomainCompositionTest` (`testTheKernelWritesTheHelpdeskModelSlot`, `testTheDefaultModelSlotHoldsNoConnectionOfThePlugin`), `tests/Shells/WordPress/DomainCompositionTest` (`theKernelWritesTheHelpdeskModelSlot`, `theDefaultModelSlotHoldsNoConnectionOfThePlugin`) | coded |
| The `#[Table]` classes give the same tables as the Moodle `install.xml` (columns in order with type, length, null, default and sequence, a primary key on the sequence column, the same indexes), which holds the failure table besides; Moodle names start with `local_middaghelpdesk_` and have at most 53 characters, columns at most 30 | `tests/Domain/SchemaParityTest` (`moodleInstallXmlHasEveryDescriptorAndTheFailureTable`, `moodleInstallXmlMatchesTheDescriptors`, `moodleNamesAreFrankenstyleAndFit`) | coded |
| The `#[Table]` classes are the tables of the WordPress schema step; WordPress names carry `middag_helpdesk_` after the site prefix; on a real database the adapter's conformance case installs every table and column of the domain schema | `tests/Domain/SchemaParityTest` (`wordPressNamesCarryTheProductPrefix`), `tests/Shells/WordPress/WpSchemaMatchesDomainTest` | coded |
| Catalogue ids match `^[a-z][a-z0-9_]*$`; the built Moodle and WordPress artifacts hold every id, and every id the domain asks for | `tests/Domain/TranslationCatalogueTest`, `tests/Build/BuildTargetMoodleArtifactTest` (`theLanguageFileHoldsEveryHostStringAndEveryCatalogueId`), `tests/Shells/WordPress/TranslationsCoverDomainKeysTest` | coded |
| Each domain recurring command has an expression or frequency that Moodle and Action Scheduler can both represent | `tests/Domain/RecurringCommandExpressionTest` | coded |
| Every domain route that is not `help.index` (GET) names a domain capability by key; no domain route is CSRF-exempt or carries `#[Cors]` or a scope | `tests/Architecture/DomainAccessDeclarationsTest` (DEMO-002) | coded |
| A route path in `domain/` carries no host prefix | `tests/Domain/RoutePrefixTest` | coded |
| An SLA escalation is written once per ticket and reason: the sweep reads only the breach mark, the handler checks the mark and writes the comment, the mark and the action in one transaction, and a refused save rolls the transaction back | `tests/EscalationTest` (`twoSweepsEscalateABreachedTicketOnce`, `aRetriedEscalationWritesOneComment`, `aTicketEscalatedOnCreationIsStillEscalatedOnceWhenItsSlaBreaches`, `aTicketTheGuardRefusesThrowsAndLeavesNoComment`) | coded |
| The escalation writes its mark on a read taken inside the transaction: a change made after the handler's first read (a status, the other worker's mark) is kept, and a mark set in between skips the escalation | `tests/EscalationTest::aWriteBetweenTheReadAndTheTransactionIsKept`, `tests/EscalationTest::aMarkSetBetweenTheReadAndTheTransactionSkipsTheEscalation` | coded |
| A ticket the saving guard refuses goes to the failure transport instead of through the retries | `tests/EscalationTest::aTicketTheGuardRefusesGoesToTheFailureTransport` | coded |
| Two workers handling the same escalation at the same time write it once: the mark is set by a conditional update, and a worker that changes no row leaves without writing | `tests/EscalationTest::twoWorkersHandlingTheSameEscalationWriteItOnce` | coded |
| The standalone composition answers with the framework HTTP semantics: 405 with `Allow`, `HEAD` on a `GET` route without a body, `OPTIONS` matched like any method when no action carries `#[Cors]`, a 301 for a `GET` that differs by a trailing slash (query kept) and a 404 for an unsafe one, 400 for a malformed JSON body or an untrusted host, problem+json when `Accept` asks for it (with `violations` on a 422) | `tests/Http/HttpSemanticsTest` | coded |
| Each code of the framework error table that the demo produces comes with its status: `not_found` 404, `method_not_allowed` 405, `validation_failed` 422, `csrf_token_mismatch` 403, `server_error` 500 | `tests/Http/ErrorCodesTableTest` (`notFound`, `methodNotAllowed`, `validationFailed`, `csrfTokenMismatch`, `serverError`) | coded |
| The framework security guarantees the demo exercises hold in its composition: a route without `#[Auth]` requires login; every declared port is bound and a refused capability is 403; an unsafe request without a valid CSRF token is 403 `csrf_token_mismatch`; a server error shows no detail outside debug; an undeclared field never reaches the stored ticket; the session and `XSRF-TOKEN` cookies carry their flags; login rotates the session and the token and logout invalidates the session | `tests/Http/SecurityGuaranteesTest` (`aRouteWithoutAuthRequiresLogin`, `everyDeclaredPortIsBoundAndARefusedCapabilityIs403`, `anUnsafeRequestWithoutAValidCsrfTokenIs403`, `aServerErrorShowsNoDetailOutsideDebug`, `anUndeclaredFieldNeverReachesTheTicket`, `cookiesCarryTheirFlags`, `loginRotatesTheSessionAndTheTokenAndLogoutInvalidatesIt`) | coded |
| The same E2E core suite runs against the standalone, Moodle and WordPress artifacts; a host account with no help-desk capability gets 403 on `/tickets` on the three targets | `e2e/core/` run with `E2E_TARGET` set to each target (the E2E jobs of standalone, Moodle and WordPress), including `e2e/core/10-plain-account-denied.spec.ts` | coded |

## Consumer impact

- **Someone who reads the demo** finds the application in `domain/`, its storage behind `domain/Persistence/`, and every host detail in one `shells/<target>/` folder. The demo reads as one app with three entry points.
- **Someone who writes an application on the framework** copies the pattern: a host-free domain folder whose code reaches storage through repositories, a module class, a shell per host that writes the boot slots and the ui mount, and architecture tests with fixtures. The framework contracts an application relies on are the same ones the demo exercises in all three hosts.
- **Someone who installs a plugin** gets a zip built by `bin/build-target` from committed lock files; the zip is self-contained (domain, production vendor, ui build, language files), needs no Composer on the host, and creates no demo data and no login.
- **A maintainer** changes business logic once, in `domain/`, and the E2E suite shows the effect in the three targets. A host difference shows up as a shell class or as an entry of the E2E differences catalogue (`e2e/targets/differences.ts`: id, targets, scenario and reason for each difference; no test is skipped outside it), never as a second copy of a controller.
- **A contributor** gets a red `DomainIsHostFreeTest` or `DomainReachesStorageThroughRepositoriesTest` when a host call, process function, facade or direct model use enters `domain/`, with the file and the category in the message.
- **Existing code.** The namespace `Middag\Demo\Standalone\` gives way to `Middag\Demo\Helpdesk\` and `Middag\Demo\Helpdesk\Shell\Standalone\`; a consumer who extended the standalone classes updates the `use` lines. The current tree maps to this layout as follows.

| Path in the current tree | Path in this layout | Reason |
|---|---|---|
| `src/Bus/` (`CommandAttempt`, `SqliteAttemptStore`, `FileWorkerHeartbeat`) | none | The FW-008 worker, failure transport and retry cover them in every target. |
| `src/Schema/CommandAttemptTable.php` | none | Table of the attempt store above. |
| `src/Command/AddCommentCommand.php`, `AddCommentCommandHandler.php`, `CreateTicketCommand.php`, `CreateTicketCommandHandler.php`, `TransitionTicketCommand.php`, `TransitionTicketCommandHandler.php`, `UpdateTicketCommand.php`, `UpdateTicketCommandHandler.php`, `EscalateSlaCommand.php`, `EscalateSlaCommandHandler.php` | `domain/Command/` | Plain commands implementing `CommandInterface` and `#[AsMessageHandler]` handlers. |
| none | `domain/Schedule/SweepSlaCommand.php`, `RemindStaleTicketsCommand.php` and their handlers | The two `#[RecurringCommand]` classes of the domain. |
| `src/Command/WorkerPingCommand.php`, `WorkerPingCommandHandler.php` | `shells/standalone/src/Command/` | Proves the standalone worker only. |
| `src/Console/WorkerConsumeCommand.php`, `ScheduleRunCommand.php` | none | `messenger:consume` and the scheduler transport of FW-025. |
| `src/Console/LogsCleanCommand.php` | none | The framework's log cleanup command of FW-025. |
| `src/Console/InstallCommand.php`, `DebugRequestCommand.php`, `MigrateDiscoverCommand.php` | `shells/standalone/src/Console/` | Console entry of the standalone shell. |
| `src/Logging/CleanLogsHandler.php`, `LevelFilteringLogger.php` | `shells/standalone/src/Logging/` | The standalone log directory and the logger option of the composition. |
| `src/Domain/{Attachment,Comment,Tag,Ticket,TicketTag,TrimmedStringCast}.php` | `domain/Persistence/Model/`, with entities in `domain/Entity/`, mappers in `domain/Persistence/Mapper/` and repositories in `domain/Persistence/Repository/` | FW-013: models behind repositories. |
| `src/Domain/Doctrine/*` (Agent, Customer, SlaPolicy, their mappers and repositories) | `domain/Entity/`, `domain/Persistence/Mapper/`, `domain/Persistence/Repository/` | Framework `AbstractRepository` and `AbstractMapper` over the connection port; host-free. |
| `src/Domain/ModuleHealthService.php` | none | Its registry has nothing to report under the rethrow policy of FW-025. |
| `src/Domain/User.php` | `shells/standalone/src/Entity/User.php`, `Persistence/UserRepository.php`, `Persistence/UserMapper.php` | The password-bearing user belongs to the app that owns login (DEMO-002). |
| `db/schema/*.php` | `domain/Schema/` as `#[Table]` classes named `helpdesk_<entity>`; `demo_users` as `shells/standalone/src/Schema/UserTable.php` (`standalone_users`) | One schema source for the three hosts. |
| `src/Schema/DemoMigrationRunner.php` | `shells/standalone/src/Schema/` | SQLite migration runner. |
| `src/Schema/HelpdeskSeeder.php` | `domain/Seed/` (sample data) and `shells/standalone/src/Seed/UserSeeder.php` (logins) | Domain data is host-free; users and passwords are the host's. |
| `src/Form/AgentPanelForm.php`, `AttachmentForm.php`, `TicketForm.php`, `AgentEntitySource.php`, `CustomerEntitySource.php` | `domain/Form/` | Framework form contracts over repositories. |
| `src/Form/LoginForm.php` | `shells/standalone/src/Form/` | Login belongs to the host. |
| `src/Hook/` | `domain/Hook/` | `HookManager` by injection. |
| `hooks/subject-length.php`, `src/Kernel/Module/DemoHookfileLoader.php` | `shells/standalone/hooks/`, `shells/standalone/src/Hook/` | Hookfiles are a host mechanism (`HookfileLoaderInterface`). |
| `src/Http/{Agent,Attachment,Customer,Dashboard,Help,Parity,Ticket,TicketApi,Ui}Controller.php` | `domain/Http/` | The framework base is enough. |
| `src/Http/CoverageController.php`, `coverage/`, `COVERAGE.md` | `shells/standalone/src/Http/`, `shells/standalone/coverage/` | Proof page of the standalone harness. |
| `src/Http/AuthController.php` | `shells/standalone/src/Http/LoginController.php` | Login is the host's. |
| `src/Http/FaultController.php` | `shells/standalone/src/Http/` | Fault routes of the standalone proof. |
| `src/Kernel/Module/FaultyModule.php`, `InMemoryFailedModuleRegistry.php` | none | `StandaloneApp` boots modules under the rethrow policy (FW-025). |
| `src/Http/ErrorPageRenderer.php`, `Middleware/MaintenanceMiddleware.php` | `shells/standalone/src/Http/` (the middleware as `MaintenanceListener` on `kernel.request`) | The `renderer` option and the maintenance gate. |
| `src/Http/Middleware/ApiRequestIdMiddleware.php` | `domain/Http/Middleware/` | Route middleware of FW-001 over HttpFoundation only. |
| `src/Http/Dto/`, `Http/Request/`, `AgentRosterQuery.php`, `TicketQueueQuery.php` | `domain/Http/` | `#[Map*]` DTOs, FormRequest, queries. |
| `src/Kernel/Bootstrap/{DemoBootstrap,DemoKernel,DemoServiceProvider,DemoBootFailurePolicy,SystemClock}.php` | none | `shells/standalone/app.php` and the composition of FW-025. |
| `src/Kernel/Bootstrap/{DemoEnv,DemoComponentContext,FlagFileMaintenanceGate}.php` | `shells/standalone/src/` | Environment, component context and maintenance bindings of the standalone composition. |
| `src/Kernel/Module/DemoModule.php` | `domain/HelpdeskModule.php` | The domain's one module. |
| `src/Mail/TicketCreatedNotifier.php`, `src/Webhook/TicketWebhookNotifier.php` | `domain/Notification/` | Symfony mail and HTTP contracts. |
| `src/Mail/CaptureMailer.php` | `shells/standalone/src/Mail/CaptureMailTransport.php` | Capture transport of the standalone outbox. |
| `src/Navigation/`, `src/Page/`, `src/Shortcode/` | `domain/Page/` | ui contracts and shortcodes. |
| `src/Observability/DebugCollector.php` | `shells/standalone/src/Observability/` | Dev bar of the standalone shell. |
| `src/Security/SuperviseCapability.php` | `domain/Security/`, beside a new `AccessCapability` | Domain capability definitions. |
| `src/Shared/Concerns/{MapsEntityLabels,RendersPages}.php` | `domain/Http/Concerns/` | Controller traits over framework and ui APIs. |
| `src/Shared/Concerns/DeclaresPublicRoute.php` | none | A route opts out of login with `#[Auth(login: false)]` (FW-020). |
| `public/index.php`, `bin/console`, `bin/debug.php` | `shells/standalone/public/`, `shells/standalone/bin/`, all requiring `shells/standalone/app.php` | Standalone entry. |
| `bin/check-vendor-ghosts.php`, `bin/coverage-md.php`, `Makefile`, `docker/`, `Dockerfile`, `docker-compose.yml`, `.env.example` | repository root, outside every artifact | Repository tooling and the standalone container image. |
| `var/` | `shells/standalone/var/`, untracked | Runtime state of the standalone app. |
| `ui/` | `ui/` | Built once with a relative base. |
| `e2e/navigation`, `e2e/business`, `e2e/api`, `e2e/errors` | `e2e/core/` | Run on the three targets. |
| `e2e/auth`, `e2e/fault` | `e2e/standalone/` | The login screen, the fault routes and the outbox exist only in the standalone shell. |
| `tests/*.php`, `tests/Fixtures`, `tests/Support`, `tests/Coverage` | `tests/Domain/`, `tests/Architecture/`, `tests/Build/`, `tests/Shells/<Target>/` with their fixtures and support | Tests follow the code they cover. |

The code of several mapped classes changes with the layout: controllers, handlers, forms, entity sources, pages and seeders read and write through repositories instead of models; `ParityController` compares the model path and the builder path through one repository method; `AgentController` names `helpdesk:supervise` by key; every other domain route names `helpdesk:access`; the `demo_*` table names give way to `helpdesk_<entity>`; handlers, `UiController` and `ModuleHooks` receive `HookManagerInterface` by injection instead of calling `HookFacade`, and `TicketController` reads the session through the request instead of `getService()`; `RendersPages` reaches profiling through the framework profile-collector port; commands implement `CommandInterface` instead of extending `AbstractCommand`.
