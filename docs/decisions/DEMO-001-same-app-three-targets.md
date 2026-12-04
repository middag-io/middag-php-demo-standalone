---
title: 'Same app, three targets: one domain folder, three shells, one ui build, one E2E suite'
status: accepted
date: 2026-12-04
last-updated: 2026-12-04
lang: en
domains: [demo, architecture, portability]
deciders: [leadership]
decision: 'The help-desk is one host-free domain/ folder (namespace Middag\Demo\Helpdesk\) that depends only on middag-io/framework and middag-io/ui, run by three shells (standalone, Moodle plugin local_middaghelpdesk, WordPress plugin middag-helpdesk) that load that same folder from one source through a built artifact, with one ui/ build and one E2E suite; an architecture test fails domain/ on any Moodle, WordPress or host-lib reference.'
related: [DEMO-002, FW-002, FW-003, FW-007, FW-008, FW-009, FW-013, FW-014, FW-015, FW-016, FW-017, FW-018, FW-019, FW-020, FW-021, FW-022, FW-023, FW-024, FW-025]
enforced_by:
  tests: [tests/Architecture/DomainIsHostFreeTest, tests/Architecture/ShellClassesDeclaredTest, tests/Architecture/NoDomainCopyTest, tests/Architecture/ComposerNoLocalRepositoryTest, tests/Architecture/DomainAccessDeclarationsTest, tests/Build/BuildTargetArtifactTest, tests/Domain/DomainDiscoveryTest, tests/Domain/SchemaParityTest]
  docs: [docs/decisions/DEMO-001-same-app-three-targets.md, e2e/README.md]
---

# DEMO-001: Same app, three targets: one domain folder, three shells, one ui build, one E2E suite

## Context

The demo proves the framework without a host. A product built on the framework, though, runs inside Moodle, inside WordPress or alone, and the claim of FW-015 ("hosts are adapters of framework ports") is only proven when one body of application code runs in all three. A demo that exists only as a standalone app proves the standalone half and leaves the portability claim as prose.

The repository holds one app in a single `src/` tree under the namespace `Middag\Demo\Standalone\`. The tree mixes three kinds of code:

- application code that needs nothing but the framework and ui packages (models, commands, handlers, forms, pages, controllers);
- code that is only valid when the app owns the process (the manual composition, the login with a password, the SQLite and Doctrine DBAL Data Mapper, the console entry, the capture mailer);
- code that a host would replace (login, capability check, schema install, queue receiver).

Nothing in the tree marks which is which, so a new host would copy the folder and edit it, and the copies would drift.

This record fixes where each kind lives, how the three targets load the same code without a copy, how the one ui build and the one E2E suite serve all three, and the test that holds the boundary. The class-by-class table of each shell and the standalone-only list are in DEMO-002. The license of each folder, the E2E target contract and the CI jobs are other records of the same set and are not decided here.

## Decision

### Folder layout

```
domain/                 the app: host-free, the only place the business logic lives
shells/
  standalone/           StandaloneApp composition, public/, bin/console, login, SQLite, seeds of users
  moodle/               plugin root files (version.php, db/, lang/, classes/), GPL folder
  wordpress/            plugin root files (middag-helpdesk.php, includes/), GPL folder
ui/                     one React build for the three targets
e2e/                    one Playwright suite, a target contract per shell
bin/build-target        builds the installable artifact of one target
tests/                  Architecture/, Domain/, Build/ plus per-shell folders
docs/decisions/         these records
```

There is no `src/` at the repository root. A shell never holds a file that is also in `domain/`, and `domain/` never holds a file that names a shell.

### Namespaces

| Folder | Namespace | Rule |
|---|---|---|
| `domain/` | `Middag\Demo\Helpdesk\` | PSR-4 root is `domain/`. The name carries no target. |
| `shells/standalone/src/` | `Middag\Demo\Helpdesk\Shell\Standalone\` | The standalone shell. |
| `shells/moodle/classes/` | `local_middaghelpdesk\` | Frankenstyle, because Moodle autoloads `classes/` by component name and requires it for scheduled and adhoc tasks, privacy providers and the plugin callbacks. A Moodle class that Moodle does not require to be frankenstyle uses `Middag\Demo\Helpdesk\Shell\Moodle\`. |
| `shells/wordpress/includes/` | `Middag\Demo\Helpdesk\Shell\WordPress\` | The plugin slug, text domain, option keys, hook names and table prefix use the prefix `middag-helpdesk` (`middag_helpdesk_` where the host forbids a hyphen). |

The domain namespace has no `Standalone`, `Moodle` or `WordPress` segment and no host prefix. A class under `Middag\Demo\Helpdesk\Shell\` or `local_middaghelpdesk\` is a shell class by name, which is what `ShellClassesDeclaredTest` and `DomainIsHostFreeTest` read.

### What lives in `domain/`

The list is closed. A new kind of file that is not in the list is a change of this record.

| Folder | Content | Framework contract |
|---|---|---|
| `domain/Model/` | Entities as `Middag\Framework\Persistence\Model` through one abstract `HelpdeskModel` that uses `OwnsModelSlot`, so the connection, casts, scopes and listeners of the help-desk never share a slot with another plugin in the same PHP process (`$fillable`, `$hidden`, casts, scopes); every model carries Symfony's `#[Exclude]` so discovery does not register it as a service | FW-013, FW-016 |
| `domain/Schema/` | One class per table with `#[Table]`, `#[Column]`, `#[Key]`, `#[Index]`; the logical table names are `helpdesk_<entity>` | FW-017 |
| `domain/Command/` | Plain classes implementing `CommandInterface`, each with a handler carrying `#[AsMessageHandler]`; `#[AsMessage(transport:)]` routing | FW-008 |
| `domain/Schedule/` | Recurring commands declared with `#[RecurringCommand]` (cron expressions limited to `*`, `*/n`, lists and ranges, plus fixed frequencies) | FW-008 |
| `domain/Event/` | Typed event objects and the listeners that react, declared with `#[AsEventListener]` | FW-007 |
| `domain/Hook/` | String hooks registered through the `HookManager` (services tagged `middag.hook_register`) | FW-007, FW-022 |
| `domain/Http/` | Controllers on `AbstractController`, FormRequests, `#[MapRequestPayload]`, `#[MapQueryString]` and `#[MapUploadedFile]` DTOs, resources, queries, route middleware (`RouteMiddlewareInterface`, `#[Middleware]`), the `UiAssetsInterface` port (DEMO-002) | FW-001, FW-002, FW-019, FW-020, FW-021 |
| `domain/Form/` | Form classes and entity sources | FW-003 |
| `domain/Page/` | ui contract pages, navigation registry, shortcodes | ui, FW-009 |
| `domain/Security/` | Capability definitions: the app's own capability names as `CapabilityDefinitionInterface` implementations, never a host capability string. A route names its capability by key or by the definition object, because a requirement that carries only a definition class cannot be evaluated by every host and is denied by the standalone checker | FW-018, FW-020 |
| `domain/Notification/` | Mail and webhook notifiers over the framework ports (`MailerInterface`, `HttpClientInterface`) | FW-023 |
| `domain/Seed/` | Seeders for tickets, comments, customers, agents and SLA policies, written over the models | FW-013 |
| `domain/translations/` | `helpdesk.<locale>.php`: one catalogue per locale, read by each shell's translator through the framework translator port | FW-015 |
| `domain/HelpdeskModule.php` | The one `AbstractModule` of the domain (see "Discovery") | FW-022, FW-025 |

A controller stays in `domain/` whenever the framework base class is enough: it extends `AbstractController`, reaches the user only through the authenticator port (FW-020), checks access only with `#[Auth]` and a domain capability definition, reaches data only through models and the database port (FW-017), and renders only through ui builders. Routes carry a path relative to a shell-owned prefix (`/tickets`, never `/local/middaghelpdesk/tickets`). Access declarations in `domain/` are closed by `DomainAccessDeclarationsTest` (DEMO-002): a route without `#[Auth]` is a failure, `#[Auth(login: false)]` appears only on the controllers of a fixed public list (the help page), and `#[Csrf(disabled: true)]` appears nowhere. Because every one of these is a framework contract, the same controller class answers in the three hosts, and the host-specific part (who is logged in, which host capability grants the domain capability, where the app is mounted) is bound by the shell.

### What lives in each shell

| Concern | `shells/standalone` | `shells/moodle` | `shells/wordpress` |
|---|---|---|---|
| HTTP entry and composition | `public/index.php` calling `StandaloneApp::create()` with the options of FW-025 | the plugin's entry script that boots the Moodle adapter and hands the request to the kernel | the plugin bootstrap that routes the mounted prefix to the kernel |
| Authentication and login | the login controller, the login form and the password-bearing `User`, over the framework `SessionAuthenticator` | Moodle login (`/login/index.php`); the adapter's authenticator over the Moodle user | `wp-login.php`; the adapter's authenticator over the WordPress user |
| Capability mapping | the framework `SessionCapabilityChecker` over the capability keys that login stores in the session | a map from each domain capability to a `db/access.php` capability | a map from each domain capability to a WordPress capability |
| Host schema | `DemoMigrationRunner` over SQLite from the `#[Table]` descriptors | `db/install.xml` and `db/upgrade.php` | table creation on activation from the descriptors, with a version tracker |
| Queue receiver | the composition's durable transport, drained by `messenger:consume` | an adhoc task class over the adapter's host transport and receiver (FW-008) | an Action Scheduler action over the adapter's host transport and receiver (FW-008) |
| Scheduler projection | the composition's scheduler transport | a hand-written `db/tasks.php` row and a scheduled task class per recurring command | an Action Scheduler recurring action per recurring command |
| Plugin identity | `composer.json` | `version.php`, `lang/en/local_middaghelpdesk.php` (plugin name), privacy provider | the plugin header, `uninstall.php` |
| Activation | `bin/console install:db` | Moodle install and upgrade | activation hook |
| ui asset and `appId` | asset URL under `public/build`, `appId` for the standalone page | asset URL under the plugin directory, its own `appId` | asset URL from `plugins_url()`, its own `appId` |

DEMO-002 lists every shell class with its host reason. A shell class does not hold business logic: it binds a port, mounts a prefix, maps a capability or projects a schedule.

### Loading the domain without a copy

The repository has one source of the domain, at `domain/`.

- The root `composer.json` declares the PSR-4 root `Middag\Demo\Helpdesk\` at `domain/`. It requires published versions of `middag-io/framework`, `middag-io/ui` and, per shell, `middag-io/moodle` or `middag-io/wordpress`. No `composer.json` in the repository declares a `path` or `vcs` repository, and `minimum-stability` is `stable`.
- `bin/build-target <standalone|moodle|wordpress>` builds the installable artifact into a clean staging directory:
  1. copy the shell folder to the artifact root (for Moodle and WordPress this is the plugin root, so `version.php` or the plugin header sits where the host expects it);
  2. copy `domain/` to `<artifact>/domain/` byte for byte, together with the ui build output;
  3. write the artifact `composer.json` from the shell's own file plus the domain PSR-4 entry `domain/`;
  4. run `composer install --no-dev --classmap-authoritative` in the staging directory, so `vendor/` holds production packages only;
  5. zip the staging directory (the Moodle zip has the top folder `middaghelpdesk`, the WordPress zip `middag-helpdesk`).
- The copy in step 2 exists only inside the staging directory and the zip. It is a build output and is never committed. `NoDomainCopyTest` fails when a PHP file under `shells/` that declares a class has the same content hash as a PHP file under `domain/`, or when `shells/` holds a directory named `domain` or a symlink into `domain/`.
- The E2E suite of a host runs against the built zip installed in that host (a real Moodle, a real WordPress). It never runs against the working tree. The standalone E2E runs against the standalone artifact built by the same script, or against the working tree through the root autoload, and both use the same `StandaloneApp::create()` call.

### One ui build

`ui/` builds once with Vite into `ui/dist/` with a manifest. `bin/build-target` copies that output into each artifact. The build holds no URL, no host path and no element id. At render time the shell supplies the asset URL and an `appId` (the id that identifies the mounted app on the page, so two plugins or a host element never collide), and the page data carries both. The ui keys are the camelCase wire keys of the ui package. The bundle is identical in the three artifacts, which `BuildTargetArtifactTest` checks by hash.

### Discovery

`HelpdeskModule` extends the framework `AbstractModule` and lives at `domain/HelpdeskModule.php`, so the directory of the module class is `domain/`. Every shell registers it in the closed module list of its composition, and `ServiceDiscovery` (FW-022) scans that directory once, the single discovery point of FW-025:

- standalone: `StandaloneApp::create(projectDir: <repo>/shells/standalone, modules: [HelpdeskModule::class, ...])`. `projectDir/src` is the shell's own directory, scanned first; the domain directory comes from the module class;
- Moodle and WordPress: the adapter composition (FW-015, FW-022) receives the same module class in its module list and a shell module for the shell's own directory. The scan, the tags (`controller.service_arguments`, `routing.controller`, `messenger.message_handler`, `kernel.event_listener`, `middag.recurring_command`, `middag.hook_register`) and the compile are the framework's, unchanged by the host.

`HelpdeskModule` registers no listener and no route by hand. It may declare the module's dependency list and nothing else that a shell would also do.

### The architecture test

`tests/Architecture/DomainIsHostFreeTest` reads every PHP file under `domain/` with `nikic/php-parser` and fails on:

- a `use` or fully qualified name outside the allow-list: `Middag\Framework\`, `Middag\Ui\`, `Symfony\` (except `Symfony\Component\PasswordHasher\`, which DEMO-002 keeps in the standalone shell), `Psr\`, `Middag\Demo\Helpdesk\` (the domain namespace only, never `...\Shell\`) and PHP's internal classes;
- any reference to `Middag\Moodle\`, `Middag\WordPress\`, `local_middaghelpdesk\`, Moodle's `core\` classes and global classes (`moodle_url`, `context_*`, the global `$DB`) or WordPress's global classes (`WP_*`, `wpdb`);
- a call to a function that is not internal to PHP, not declared by the framework or ui packages and not declared in `domain/` (this catches `get_string`, `require_login`, `has_capability`, `add_action`, `wp_*`, `__`);
- `global`, `$GLOBALS` and `$_SESSION`;
- host constants (`ABSPATH`, `WPINC`, `MOODLE_INTERNAL`, `CFG`);
- `require` or `include` of a path outside `domain/`.

The test is proven by its own fixtures: `tests/Architecture/Fixtures/` holds one file per forbidden category and each fixture must make the test fail. `ShellClassesDeclaredTest` (DEMO-002) is its mirror for `shells/*`.

### Current tree to target layout

The standalone-only items are the ones DEMO-002 closes (password `User`, Doctrine DBAL Data Mapper, SQLite, console). The Doctrine variants of Agent, Customer and SlaPolicy stay in the standalone shell as the Data Mapper showcase over the same tables; the domain holds the Model version of those three entities.

| Current folder or file | Target | Reason |
|---|---|---|
| `src/Bus/` (`CommandAttempt`, `SqliteAttemptStore`, `FileWorkerHeartbeat`) | none | The FW-008 worker, failure transport and retry replace them in every target. |
| `src/Schema/CommandAttemptTable.php` | none | Table of the attempt store above. |
| `src/Command/*Command.php` and `*CommandHandler.php` (ticket, comment, escalation) | `domain/Command/` | Plain commands and `#[AsMessageHandler]` handlers. |
| `src/Command/EscalateSla*` | `domain/Command/` plus `domain/Schedule/` | The SLA sweep is a `#[RecurringCommand]`. |
| `src/Command/WorkerPing*` | `shells/standalone/src/` | Proves the standalone worker only. |
| `src/Console/WorkerConsumeCommand.php`, `ScheduleRunCommand.php` | none | `messenger:consume` and the scheduler transport of FW-025 replace them. |
| `src/Console/InstallCommand.php`, `DebugRequestCommand.php`, `LogsCleanCommand.php`, `MigrateDiscoverCommand.php` | `shells/standalone/src/Console/` | Console entry of the standalone shell. |
| `src/Logging/CleanLogsHandler.php` | `domain/Command/` (with a `#[RecurringCommand]` in `domain/Schedule/`) | The log cleanup runs in every target. |
| `src/Logging/LevelFilteringLogger.php` | `shells/standalone/src/` | Logger binding of the composition. |
| `src/Domain/{Attachment,Comment,Tag,Ticket,TicketTag,TrimmedStringCast}.php` | `domain/Model/` | Models and their cast. |
| `src/Domain/ModuleHealthService.php` | `domain/Http/` (read by the health page) | Uses a framework port only. |
| `src/Domain/User.php` | `shells/standalone/src/Model/` | A password-bearing user belongs to the app that owns login (DEMO-002). |
| `src/Domain/Doctrine/*` (Agent, Customer, SlaPolicy, mappers, repositories) | `shells/standalone/src/Doctrine/` | Doctrine DBAL Data Mapper is standalone-only. The domain holds Model versions of the three entities in `domain/Model/`. |
| `db/schema/*.php` | `domain/Schema/` as `#[Table]` classes (the `demo_users` table goes to `shells/standalone/src/Schema/`) | One schema source for the three hosts; `helpdesk_<entity>` names. |
| `src/Schema/DemoMigrationRunner.php` | `shells/standalone/src/Schema/` | SQLite migration runner. |
| `src/Schema/HelpdeskSeeder.php` | `domain/Seed/` (the login users it creates go to `shells/standalone/src/Seed/`) | Domain data is host-free; users and passwords are the host's. |
| `src/Form/` (`AgentPanelForm`, `AttachmentForm`, `TicketForm`, entity sources) | `domain/Form/` | Framework form contracts. |
| `src/Form/LoginForm.php` | `shells/standalone/src/Form/` | Login belongs to the host. |
| `src/Hook/` | `domain/Hook/` | `HookManager`. |
| `hooks/subject-length.php` and `src/Kernel/Module/DemoHookfileLoader.php` | `shells/standalone/` | Hookfiles are a host mechanism (`HookfileLoaderInterface`). |
| `src/Http/*Controller.php` (Agent, Attachment, Coverage, Customer, Dashboard, Help, Parity, Ticket, TicketApi, Ui) | `domain/Http/` | The framework base is enough (see the exception below). |
| `src/Http/AuthController.php` | `shells/standalone/src/Http/` | Login is the host's. |
| `src/Http/FaultController.php` | `shells/standalone/src/Http/` | Fault routes of the standalone proof. |
| `src/Kernel/Module/FaultyModule.php`, `InMemoryFailedModuleRegistry.php` | none | `StandaloneApp` boots modules under the rethrow policy (FW-025), so a module that fails to boot stops the app and these two classes prove nothing. |
| `src/Http/ErrorPageRenderer.php`, `Middleware/MaintenanceMiddleware.php` | `shells/standalone/src/Http/` (the middleware becomes a `kernel.request` listener) | The `renderer` option of the composition and the maintenance gate port. |
| `src/Http/Middleware/ApiRequestIdMiddleware.php` | `domain/Http/Middleware/` | Route middleware of FW-001 (`RouteMiddlewareInterface`), over HttpFoundation only. |
| `src/Http/Dto/`, `Http/Request/`, `AgentRosterQuery`, `TicketQueueQuery` | `domain/Http/` | `#[Map*]` DTOs, FormRequest, queries. |
| `src/Kernel/Bootstrap/` (`DemoBootstrap`, `DemoKernel`, `DemoServiceProvider`, `DemoBootFailurePolicy`) | none | The `StandaloneApp::create()` call in `shells/standalone/public/index.php` replaces them. |
| `src/Kernel/Bootstrap/{DemoEnv,DemoComponentContext,FlagFileMaintenanceGate}.php` | `shells/standalone/src/` | Environment, component context and maintenance bindings of the standalone composition. |
| `src/Kernel/Bootstrap/SystemClock.php` | none | The Symfony clock of the composition serves the scheduler. |
| `src/Kernel/Module/DemoModule.php` | `domain/HelpdeskModule.php` | The domain's one module. |
| `src/Mail/TicketCreatedNotifier.php`, `src/Webhook/TicketWebhookNotifier.php` | `domain/Notification/` | Framework mail and HTTP ports. |
| `src/Mail/CaptureMailer.php` | `shells/standalone/src/Mail/` | Capture transport for the standalone outbox, bound as the mail transport of the composition. |
| `src/Navigation/`, `src/Page/`, `src/Shortcode/` | `domain/Page/` | ui contracts and shortcodes. |
| `src/Observability/DebugCollector.php` | `shells/standalone/src/` | Dev bar of the standalone shell. The domain reaches profiling only through the framework profile-collector port. |
| `src/Security/SuperviseCapability.php` | `domain/Security/` | Domain capability definition. |
| `src/Shared/Concerns/{MapsEntityLabels,RendersPages}.php` | `domain/Http/Concerns/` | Controller traits over framework and ui APIs. |
| `src/Shared/Concerns/DeclaresPublicRoute.php` | none | A route opts out of login with `#[Auth(login: false)]` (FW-020); no interface or trait marks a public controller. |
| `public/index.php`, `bin/console`, `bin/debug.php` | `shells/standalone/public/`, `shells/standalone/bin/` | Standalone entry. |
| `bin/check-vendor-ghosts.php`, `bin/coverage-md.php` | `bin/` (repository tooling) | Not part of any artifact. |
| `ui/`, `e2e/` | `ui/`, `e2e/` | Shared by the three targets. |
| `tests/` | `tests/Domain/`, `tests/Architecture/`, `tests/Build/`, `tests/Shells/<target>/` | Tests follow the code they cover. |

The move changes the code of the classes that mapped files depend on. The controllers of agents, customers, tickets and the dashboard, the forms and entity sources, and the seeder read the three Doctrine entities in `src/`; in `domain/` they read the `Model` versions of Agent, Customer and SlaPolicy (`domain/Model/`) and never a repository of the Data Mapper. `RendersPages` stops reading `DebugCollector` and reaches profiling through the framework profile-collector port. Both are part of the move and are covered by `DomainIsHostFreeTest`, which fails on any `use` of `...\Shell\` from `domain/`.

## Symfony/Laravel reference

**Symfony.** A reusable unit of application behaviour is a bundle: `Symfony\Component\HttpKernel\Bundle\Bundle` (`http-kernel/Bundle/Bundle.php`; 7.4: `getContainerExtension()` at `:63`, `getPath()` at `:99`, `build()` at `:54`; 8.1: `getContainerExtension()` at `:33`, `getPath()` at `:65`, no `build()` in this class) and `AbstractBundle` (`http-kernel/Bundle/AbstractBundle.php`; 7.4: `:42` and `:51`; 8.1: `:24` and `:29`). The application's own code lives in `src/` and is registered by `FileLoader::registerClasses()` (`dependency-injection/Loader/FileLoader.php`, 7.4 `:120`, 8.1 `:128`) over a prototype definition with an exclude list, as `config/services.yaml` does with `resource: '../src/'`. A bundle registers its services through an extension (for example `framework-bundle/DependencyInjection/FrameworkExtension.php`) and brings its own directory. The domain folder plays the part of a bundle: it holds the behaviour, is registered through a module class (`HelpdeskModule`, the module name of FW-022 for a bundle) and is scanned through the same `registerClasses()`. The shell plays the part of the application and its front controller: it owns the kernel, the environment and the entry point.

**Laravel.** A package ships behaviour and a service provider that tells the host app where its parts are: `Illuminate\Support\ServiceProvider` (`Support/ServiceProvider.php`) offers `loadRoutesFrom()` (`:198`), `loadViewsFrom()` (`:212`), `loadTranslationsFrom()` (`:251`), `loadMigrationsFrom()` (`:277`) and `publishes()` (`:342`), and `Foundation/PackageManifest.php` with `Foundation/Console/PackageDiscoverCommand.php` discovers providers from installed packages. The package carries its routes, translations and migrations in its own folder and the app only points at them. The `domain/` folder carries its routes (`#[Route]`), translations (`domain/translations/`) and schema (`domain/Schema/`) in the same way, and each shell points at them through the module registration instead of a provider.

Neither framework asks the reusable unit to copy its files into the app. Both ship the unit as a package that the app's autoloader reaches. The artifact built by `bin/build-target` has the same effect for a host that has no application autoloader of its own: the plugin zip carries `domain/` and a production `vendor/`, and the plugin's autoloader reaches both.

## Deliberate exceptions

- **Controllers in `domain/`.** FW-002 and FW-014 let a controller choose its base class. The domain keeps its controllers because the framework base is enough for them (see "What lives in `domain/`"). This differs from a layout where each host writes its own controller and only a service layer is shared. A controller moves to a shell, and is listed in DEMO-002, only when it needs something the base class does not give: the login controller (the host owns login), the fault controller (a standalone proof) and the maintenance and error rendering classes (composition options).
- **Standalone-only code in `shells/standalone`.** The password `User`, the Doctrine DBAL Data Mapper, SQLite and the console are valid only where the app owns the process. They stay out of `domain/` even though the framework supports them, because the Moodle and WordPress hosts have their own user, database and cron.
- **Shell folders under their own license terms.** `shells/moodle` and `shells/wordpress` sit under licenses that the host directories require. The license split is the subject of DEMO-003. This record only fixes that the license follows the folder, so a folder boundary is also a license boundary.
- **Models in the domain.** FW-013 keeps `Model` as an infrastructure Active Record and sends domain code through repositories. The demo's domain extends `HelpdeskModel` (a `Model`) on purpose: it is the worked example of Model semantics (events, global scopes, casts, collections) that FW-013 names the demo as a consumer of, and `Model` runs on the connection port of all three hosts. The slot trait of FW-016 keeps the help-desk's Model state apart from other plugins in the same process.
- **Two domain shapes for the same table.** The domain holds a Model for Agent, Customer and SlaPolicy, and the standalone shell holds a Data Mapper over the same tables. The two are kept to show both persistence styles; the domain never imports the Data Mapper.
- **Frankenstyle names in the Moodle shell.** `local_middaghelpdesk\` is not the domain naming scheme. Moodle requires it for classes it loads by component name, so it stays inside `shells/moodle/classes/`.
- **Build-time copy.** The artifact holds a copy of `domain/`. It is not a copy in the repository: it is a build output, hash-compared by `NoDomainCopyTest` against the one source, and it is the object the host E2E runs against.

## Tests that prove it

| Clause | Test | State |
|---|---|---|
| `domain/` imports only the allow-listed namespaces and no host class, function, global or constant | `tests/Architecture/DomainIsHostFreeTest` (`domainImportsOnlyAllowedNamespaces`, `domainCallsNoHostFunction`, `domainUsesNoHostGlobalOrConstant`, `domainIncludesOnlyDomainFiles`) | planned |
| Each forbidden category has a fixture that makes the test fail | `tests/Architecture/DomainIsHostFreeTest` (`everyForbiddenCategoryFixtureFails`) | planned |
| Every class under `shells/*` is declared in the DEMO-002 table | `tests/Architecture/ShellClassesDeclaredTest` | planned |
| No class file under `shells/*` has the content of a file under `domain/`, no `shells/*/domain` directory and no symlink into `domain/` exist | `tests/Architecture/NoDomainCopyTest` | planned |
| No `composer.json` declares a `path` or `vcs` repository or `minimum-stability` below `stable` | `tests/Architecture/ComposerNoLocalRepositoryTest` | planned |
| The domain namespace is `Middag\Demo\Helpdesk\` and PSR-4 resolves every class under `domain/` | `tests/Domain/DomainAutoloadTest` | planned |
| `bin/build-target` builds each artifact with `domain/`, the ui build and a no-dev `vendor/`, and the three ui bundles have the same hash | `tests/Build/BuildTargetArtifactTest` (`standalone`, `moodle`, `wordpress`, `uiBundleIsIdentical`) | planned |
| The Moodle zip has `version.php` at the plugin root and the WordPress zip has the plugin header, both beside `domain/` | `tests/Build/BuildTargetArtifactTest` (`hostMetadataAtPluginRoot`) | planned |
| `HelpdeskModule` is the only entry that registers the domain, and `ServiceDiscovery` registers its controllers, handlers, listeners, recurring commands and hooks | `tests/Domain/DomainDiscoveryTest` | planned |
| Every model carries `#[Exclude]` and no model is registered as a service | `tests/Domain/DomainDiscoveryTest` (`modelsAreNotServices`) | planned |
| The `#[Table]` classes of `domain/Schema/` produce the same tables as the Moodle `install.xml` and the WordPress activation | `tests/Domain/SchemaParityTest` | planned |
| Each domain recurring command has an expression that Moodle and Action Scheduler can both represent | `tests/Domain/RecurringCommandExpressionTest` | planned |
| A route path in `domain/` carries no host prefix | `tests/Domain/RoutePrefixTest` | planned |
| The same E2E core suite runs against the standalone, Moodle and WordPress targets, each against the built artifact | `e2e/core/` run with `E2E_TARGET` set to each target | planned |

## Consumer impact

- **Someone who reads the demo** finds the application in `domain/` and every host detail in one `shells/<target>/` folder. The demo reads as one app with three entry points, not as a standalone app with notes about hosts.
- **Someone who writes a product on the framework** copies the pattern: a host-free domain folder, a module class, a shell per host, and an architecture test with fixtures. The framework contracts a product relies on are the same ones the demo exercises in all three hosts.
- **Someone who installs a plugin** gets a zip built by `bin/build-target`; the zip is self-contained (domain, production vendor, ui build) and needs no Composer on the host.
- **A maintainer** changes business logic once, in `domain/`, and the E2E suite shows the effect in the three targets. A host difference shows up as a shell class or as an entry in the E2E differences catalogue (DEMO-004), never as a second copy of a controller.
- **A contributor** gets a red `DomainIsHostFreeTest` when a host call, global or constant enters `domain/`, with the file and the category in the message.
- **Existing code** moves as the mapping table lists. The namespace change from `Middag\Demo\Standalone\` to `Middag\Demo\Helpdesk\` and `Middag\Demo\Helpdesk\Shell\Standalone\` is mechanical, and a consumer who extended the standalone classes updates the `use` lines.
