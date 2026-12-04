---
title: 'Shell boundary: a closed table of the classes of each shell, each with its host reason'
status: accepted
date: 2026-12-04
last-updated: 2026-12-04
lang: en
domains: [demo, architecture, portability, security]
deciders: [leadership]
decision: 'Every class under shells/standalone, shells/moodle and shells/wordpress is a row of one closed table with its fully qualified name and its host reason, and ShellClassesDeclaredTest fails a class that has no row; the password User and hasher, the Doctrine DBAL Data Mapper, SQLite and the console exist only in the standalone shell, and in every shell the access gate, the capability check and the CSRF check are the framework ports and the adapter implementations, never a shell class.'
related: [DEMO-001, DEMO-003, FW-008, FW-013, FW-015, FW-016, FW-017, FW-018, FW-020, FW-021, FW-022, FW-023, FW-024, FW-025]
enforced_by:
  tests: [tests/Architecture/ShellClassesDeclaredTest, tests/Architecture/ShellHoldsNoSecurityCodeTest, tests/Architecture/DomainAccessDeclarationsTest, tests/Architecture/PasswordHasherOnlyInStandaloneTest, tests/Architecture/StandaloneOnlyStaysInStandaloneTest, tests/Shells/Standalone/StandaloneSecurityDefaultsTest, tests/Shells/Moodle/MoodleCapabilityMapTest, tests/Shells/WordPress/WordPressCapabilityMapTest]
  docs: [docs/decisions/DEMO-002-shell-boundary.md, shells/moodle/README.md, shells/wordpress/README.md]
---

# DEMO-002: Shell boundary: a closed table of the classes of each shell, each with its host reason

## Context

DEMO-001 puts the help-desk in one host-free `domain/` folder and runs it in three shells. The folder boundary only holds if the shells stay thin. A shell that grows a ticket rule, a second access check or a private copy of a domain class turns the "same app" claim into three apps that share a name.

The risk is concentrated in four places:

- **Login and password.** A product that owns its process owns its users and their passwords. A Moodle or WordPress plugin does not: the host owns the user, the login screen and the credential store. A password column, a hasher call or a login controller that reaches a host shell is a second, weaker login next to the host's.
- **Persistence style.** The framework supports Active Record (`Model`, FW-013) and a Doctrine DBAL Data Mapper. The domain is written over `Model` because `Model` runs on the connection port of every host. The Data Mapper needs a DBAL connection, which exists only when the app opens its own database.
- **Process ownership.** SQLite, a console, a capture mail transport and a debug bar are valid when the app owns the process, the database, the cron and the mailer. In a host those belong to the host.
- **Access, capability and CSRF.** FW-020 and FW-021 fix one gate and one CSRF verifier port for all targets. Each host binds its own implementation. A shell class that checks a capability or verifies a token by itself reopens the question the framework closed.

DEMO-001 fixes what lives in `domain/` and gives the shell responsibilities per concern. This record closes the list of classes in each shell, fixes what is standalone-only, and fixes what each shell does for CSRF, the access gate, the capability mapping and the password hasher. The license of each folder, the E2E target contract and the CI jobs are other records of the set.

## Decision

### The table is closed

Every class, interface, trait and enum declared in a PHP file under `shells/standalone/`, `shells/moodle/` or `shells/wordpress/` is a row of the tables below. A row has the fully qualified name, the kind, and the host reason. A row with an empty reason is invalid. The reason names the host fact that forces the class into a shell, in one sentence: what the host owns that the framework has no port for, or which framework port the class binds.

`tests/Architecture/ShellClassesDeclaredTest` parses this record and every PHP file under `shells/` with `nikic/php-parser` and fails when:

- a declared class has no row;
- a row has no declared class while its shell folder exists (the tables and the folders are equal, in both directions);
- a row has an empty reason or a reason that repeats its class name;
- a class sits in `shells/<target>/` under a namespace of another target;
- a PHP file in a shell declares no class and is not in the table "Host files without a class".

A shell class is added by adding its row in the same change. A row is a change of this record.

A shell class holds no business rule. It binds a port, mounts a prefix, maps a domain capability to a host capability, projects a task or a schedule, or seeds host users. `ShellHoldsNoSecurityCodeTest` and `StandaloneOnlyStaysInStandaloneTest` (below) hold the two parts of that rule that the table cannot.

### The domain port for assets

The ui asset URL and the `appId` of DEMO-001 reach the pages through one interface that `domain/` owns, `Middag\Demo\Helpdesk\Http\Ui\UiAssetsInterface` (`assetUrl(string $entry): string`, `appId(): string`). It names no host, so it passes `DomainIsHostFreeTest`, and each shell has exactly one implementation (a row below). A domain page reads the interface and never builds a URL.

### Standalone-only code

The following exist only in `shells/standalone` and in no other folder. `StandaloneOnlyStaysInStandaloneTest` fails when any of them appears elsewhere.

| Item | Why it is standalone-only |
|---|---|
| The `User` model with a password hash, the `demo_users` table and the user seeder | The app that owns the process owns its users. Moodle and WordPress own the user and the credential store. |
| The login controller and the login form | The host owns the login screen and the login flow. |
| The password hasher binding and every call to it (`hash()`, `verify()`) | Only the code that stores or checks a password needs a hasher. Only the standalone shell does. |
| The Doctrine DBAL Data Mapper (entities, mappers, repositories) | The mapper needs a DBAL connection, which the standalone composition opens from `databaseUrl` (FW-025). The hosts use their own connection port (FW-017). |
| SQLite and the migration runner over it | The standalone composition opens its own database. The hosts own theirs and install their schema by their own mechanism (see "Schema" in DEMO-001). |
| The console entry and its commands | `StandaloneApp::console()` (FW-025) exists only in the composition that owns the process. Moodle has the CLI scripts and tasks it provides, WordPress has WP-CLI. |
| The capture mail transport and the debug bar | A host sends mail and shows its profiler through its own services. |
| The fault controller and the worker ping | They prove the standalone runtime (error rendering, the worker). |

Two rules follow:

- **Password hasher.** `tests/Architecture/PasswordHasherOnlyInStandaloneTest` fails when a file outside `shells/standalone/` names `Symfony\Component\PasswordHasher\`, `PasswordHasherInterface`, `password_hash`, `password_verify`, `hash_equals` on a password, or a column named `password` or `password_hash`. The `domain/` folder therefore cannot verify a password, and neither can the Moodle or WordPress shell.
- **Data Mapper and SQLite.** The domain holds `Model` versions of the Agent, Customer and SlaPolicy entities in `domain/Model/` (DEMO-001). The Doctrine variants in the standalone shell read and write the same tables through DBAL and have one consumer, a read-only showcase page that is excluded from the host targets in the E2E difference catalogue.

### Standalone shell

Namespace `Middag\Demo\Helpdesk\Shell\Standalone\`, folder `shells/standalone/src/`. The standalone composition is the `StandaloneApp::create()` call of FW-025 in `shells/standalone/public/index.php` and `shells/standalone/bin/console`, so the shell has no composition class. The options that the call needs (authenticator, access default, renderer, logger, modules, transports, database URL) are supplied by the classes below and by `shells/standalone/config/services.php`, which declares no class.

| Class | Kind | Host reason | Origin |
|---|---|---|---|
| `Middag\Demo\Helpdesk\Shell\Standalone\Config\DemoEnv` | env reader | Reads the process environment, loaded from `.env` files, for the options of `create()`. A host has its own configuration (`ConfigResolverInterface`). | `Kernel/Bootstrap/DemoEnv` |
| `Middag\Demo\Helpdesk\Shell\Standalone\Config\DemoComponentContext` | `HostComponentContextInterface` | Names the standalone component, its base path and asset version. A host describes its own plugin (FW-015). | `Kernel/Bootstrap/DemoComponentContext` |
| `Middag\Demo\Helpdesk\Shell\Standalone\Maintenance\FlagFileMaintenanceGate` | `MaintenanceGateInterface` | Reads a flag file. Moodle and WordPress have their own maintenance state. | `Kernel/Bootstrap/FlagFileMaintenanceGate` |
| `Middag\Demo\Helpdesk\Shell\Standalone\Http\MaintenanceListener` | `#[AsEventListener]` on `kernel.request` | Answers 503 from the maintenance gate at priority 255, above the session and the router, as a listener of the composition's own dispatcher (FW-025). Hosts show their own maintenance page. | `Http/Middleware/MaintenanceMiddleware` |
| `Middag\Demo\Helpdesk\Shell\Standalone\Hook\DemoHookfileLoader` | `HookfileLoaderInterface` | Loads the plain PHP hookfiles of `shells/standalone/hooks/`. Hookfiles are a host mechanism (FW-015). | `Kernel/Module/DemoHookfileLoader` |
| `Middag\Demo\Helpdesk\Shell\Standalone\Http\ErrorPageRenderer` | `ExceptionRendererInterface` | The `renderer` option of `create()`: the standalone error page, with no detail in a 500 unless debug is on (FW-025). | `Http/ErrorPageRenderer` |
| `Middag\Demo\Helpdesk\Shell\Standalone\Logging\LevelFilteringLogger` | PSR-3 logger | The `logger` option of `create()`: filters by `LOG_LEVEL`. The composition wraps it in `RedactingLogger` (FW-025). Hosts log through their own destination. | `Logging/LevelFilteringLogger` |
| `Middag\Demo\Helpdesk\Shell\Standalone\Observability\DebugCollector` | response decorator | Renders the debug bar into standalone HTML from the framework profile collector. Hosts have their own debug tools. | `Observability/DebugCollector` |
| `Middag\Demo\Helpdesk\Shell\Standalone\Ui\StandaloneUiAssets` | `UiAssetsInterface` | Serves the ui build from `public/build` with the standalone `appId`. | new |
| `Middag\Demo\Helpdesk\Shell\Standalone\Model\User` | `Model` | The user store with a password hash, `capabilities` and the login lookup. The standalone app owns its users. | `Domain/User` |
| `Middag\Demo\Helpdesk\Shell\Standalone\Schema\UserTable` | `#[Table]` descriptor | The `demo_users` table. No other target has a user table. | `db/schema/demo_users` |
| `Middag\Demo\Helpdesk\Shell\Standalone\Seed\UserSeeder` | seeder | Creates the standalone logins and their password hashes with the composition's hasher. Hosts create users with their own tools (see the Moodle and WordPress seeders). | `User::seedDemoUsers`, `HelpdeskSeeder` (users part) |
| `Middag\Demo\Helpdesk\Shell\Standalone\Http\LoginController` | controller | The login and logout routes, `#[Auth(login: false)]`. They call the framework `SessionAuthenticator::login()` after the hasher accepted the password, and refuse an unknown user and a wrong password with the same answer. The host owns login elsewhere. | `Http/AuthController` |
| `Middag\Demo\Helpdesk\Shell\Standalone\Form\LoginForm` | form | The login form of the login controller. Its password field carries `#[Assert\Length(max: PasswordHasherInterface::MAX_PASSWORD_LENGTH, countUnit: Length::COUNT_BYTES)]` (FW-023), so a long input is a 422 and never an exception. | `Form/LoginForm` |
| `Middag\Demo\Helpdesk\Shell\Standalone\Schema\DemoMigrationRunner` | `MigrationRunner` subclass (FW-017) | Installs and upgrades the domain `#[Table]` descriptors and `UserTable` on SQLite. Moodle installs through XMLDB and WordPress through `dbDelta()`. | `Schema/DemoMigrationRunner` |
| `Middag\Demo\Helpdesk\Shell\Standalone\Doctrine\Agent` | Data Mapper entity | Doctrine DBAL Data Mapper, standalone-only. | `Domain/Doctrine/Agent` |
| `Middag\Demo\Helpdesk\Shell\Standalone\Doctrine\AgentMapper` | mapper | Row to `Agent` translation over DBAL. | `Domain/Doctrine/AgentMapper` |
| `Middag\Demo\Helpdesk\Shell\Standalone\Doctrine\AgentRepository` | repository | Finders over the agents table through DBAL. | `Domain/Doctrine/AgentRepository` |
| `Middag\Demo\Helpdesk\Shell\Standalone\Doctrine\Customer` | Data Mapper entity | Doctrine DBAL Data Mapper, standalone-only. | `Domain/Doctrine/Customer` |
| `Middag\Demo\Helpdesk\Shell\Standalone\Doctrine\CustomerMapper` | mapper | Row to `Customer` translation over DBAL. | `Domain/Doctrine/CustomerMapper` |
| `Middag\Demo\Helpdesk\Shell\Standalone\Doctrine\CustomerRepository` | repository | Finders over the customers table through DBAL. | `Domain/Doctrine/CustomerRepository` |
| `Middag\Demo\Helpdesk\Shell\Standalone\Doctrine\SlaPolicy` | Data Mapper entity | Doctrine DBAL Data Mapper, standalone-only. | `Domain/Doctrine/SlaPolicy` |
| `Middag\Demo\Helpdesk\Shell\Standalone\Doctrine\SlaPolicyMapper` | mapper | Row to `SlaPolicy` translation over DBAL. | `Domain/Doctrine/SlaPolicyMapper` |
| `Middag\Demo\Helpdesk\Shell\Standalone\Doctrine\SlaPolicyRepository` | repository | Finders over the SLA policies table through DBAL. | `Domain/Doctrine/SlaPolicyRepository` |
| `Middag\Demo\Helpdesk\Shell\Standalone\Http\DataMapperShowcaseController` | controller | The one consumer of the Doctrine repositories: a read-only page for the agents, customers and SLA policies, `#[Auth]` with the supervise capability. | new |
| `Middag\Demo\Helpdesk\Shell\Standalone\Mail\CaptureMailTransport` | Symfony mail `TransportInterface` | Writes each message to `var/mail/` for the E2E outbox. `shells/standalone/config/services.php` binds it as the mail transport under which the framework's `Mailer` is built (FW-023), so `mailerDsn` keeps its default. A host sends through its own mailer. | `Mail/CaptureMailer` |
| `Middag\Demo\Helpdesk\Shell\Standalone\Console\InstallCommand` | `#[AsCommand]` | Creates the SQLite schema and seeds the standalone data. Console commands exist only where the app owns the process. | `Console/InstallCommand` |
| `Middag\Demo\Helpdesk\Shell\Standalone\Console\DebugRequestCommand` | `#[AsCommand]` | Replays a request through `StandaloneApp::handle()` for debugging. | `Console/DebugRequestCommand` |
| `Middag\Demo\Helpdesk\Shell\Standalone\Console\LogsCleanCommand` | `#[AsCommand]` | Runs the log cleanup on demand from the console. The recurring run is the domain schedule. | `Console/LogsCleanCommand` |
| `Middag\Demo\Helpdesk\Shell\Standalone\Console\MigrateDiscoverCommand` | `#[AsCommand]` | Lists the `#[Table]` descriptors the migration runner would apply. | `Console/MigrateDiscoverCommand` |
| `Middag\Demo\Helpdesk\Shell\Standalone\Command\WorkerPingCommand` | command | A health probe for the standalone worker. The hosts have their own task runners. | `Command/WorkerPingCommand` |
| `Middag\Demo\Helpdesk\Shell\Standalone\Command\WorkerPingCommandHandler` | `#[AsMessageHandler]` | Handles the probe. | `Command/WorkerPingCommandHandler` |
| `Middag\Demo\Helpdesk\Shell\Standalone\Http\FaultController` | controller | Routes that exist only with `DEMO_FAULT_MODE=1` and prove the error renderer and the outbox. | `Http/FaultController` |

The standalone shell has no queue receiver and no scheduler projection: its durable transport is the Doctrine transport that `create()` builds from `transports`, drained by `messenger:consume`, and the scheduler transport `scheduler_default` is registered by the composition (FW-025, FW-008).

### Moodle shell

Namespace `local_middaghelpdesk\` for the classes that Moodle requires to be frankenstyle (scheduled and adhoc tasks, the privacy provider), `Middag\Demo\Helpdesk\Shell\Moodle\` for the others. Base classes and ports come from `middag-io/moodle`.

| Class | Kind | Host reason |
|---|---|---|
| `local_middaghelpdesk\task\messenger_adhoc_task` | `adhoc_task` | Moodle runs an adhoc task by its class under `classes/task/`. It extends the task base of `middag-io/moodle` (FW-008), carries one envelope and runs `WorkerFactory::run()` over a one-envelope receiver, with the failure semantics of FW-008. The asynchronous transport of the domain is the adapter's host transport over `adhoc_task`. |
| `local_middaghelpdesk\task\escalate_sla_task` | `scheduled_task` | Moodle runs a scheduled task by its class, named in `db/tasks.php`. It fires the SLA sweep, the `#[RecurringCommand]` in `domain/Schedule/`, from the adapter's `RecurringCommandCatalog` projection (FW-008). |
| `local_middaghelpdesk\task\clean_logs_task` | `scheduled_task` | The same, for the log cleanup recurring command. |
| `local_middaghelpdesk\privacy\provider` | `core_privacy` provider | Moodle requires a privacy provider of a plugin that stores personal data (tickets and comments). |
| `Middag\Demo\Helpdesk\Shell\Moodle\HelpdeskMoodleModule` | `AbstractModule` | The module the Moodle composition lists next to `HelpdeskModule` (the `setBuilder` path of FW-022, with `KernelPasses::register()`). Its `build()` binds the three shell ports below and tags the ids that `lib.php` and the tasks read by id with `middag.host_entry`. |
| `Middag\Demo\Helpdesk\Shell\Moodle\MoodleComponentContext` | `HostComponentContextInterface` | Names `local_middaghelpdesk`, its base path and the asset version from `version.php`. |
| `Middag\Demo\Helpdesk\Shell\Moodle\MoodleCapabilityMap` | capability map | Maps each domain capability to a `local/middaghelpdesk:<name>` capability of `db/access.php`, as the capability checker of `middag-io/moodle` resolves it; the seam through which the checker reads the map is the adapter's. |
| `Middag\Demo\Helpdesk\Shell\Moodle\MoodleUiAssets` | `UiAssetsInterface` | Builds the asset URL under the plugin directory with the Moodle `appId`. |
| `Middag\Demo\Helpdesk\Shell\Moodle\Seed\MoodleRoleSeeder` | seeder | Creates the test users and assigns the plugin roles through Moodle's user and role APIs, from `cli/seed.php`. |

### WordPress shell

Namespace `Middag\Demo\Helpdesk\Shell\WordPress\`, prefix `middag-helpdesk` (`middag_helpdesk_` where WordPress forbids a hyphen). Ports come from `middag-io/wordpress`.

| Class | Kind | Host reason |
|---|---|---|
| `Middag\Demo\Helpdesk\Shell\WordPress\HelpdeskWordPressModule` | `AbstractModule` | The module the WordPress composition lists next to `HelpdeskModule`. Its `build()` binds the three shell ports below and tags the ids that hook callbacks read by id with `middag.host_entry`. |
| `Middag\Demo\Helpdesk\Shell\WordPress\WordPressComponentContext` | `HostComponentContextInterface` | One context per product, never the process-wide slot, because several plugins share a PHP process (FW-015). |
| `Middag\Demo\Helpdesk\Shell\WordPress\WordPressCapabilityMap` | capability map | Maps each domain capability to a `middag_helpdesk_<name>` WordPress capability, as the capability checker of `middag-io/wordpress` resolves it; the seam through which the checker reads the map is the adapter's. |
| `Middag\Demo\Helpdesk\Shell\WordPress\WordPressUiAssets` | `UiAssetsInterface` | Builds the asset URL from `plugins_url()` with the WordPress `appId`. |
| `Middag\Demo\Helpdesk\Shell\WordPress\Activation\Activator` | activation callback | WordPress runs plugin setup in the activation hook: it applies the `#[Table]` descriptors through the adapter's schema path and fails early, naming the command, when a cron `#[RecurringCommand]` has no Action Scheduler (FW-008). |
| `Middag\Demo\Helpdesk\Shell\WordPress\Activation\CapabilityInstaller` | activation callback | Registers the plugin capabilities on the WordPress roles, because WordPress has no `db/access.php`. |
| `Middag\Demo\Helpdesk\Shell\WordPress\Admin\AdminMenu` | admin hook | Mounts the domain pages as WordPress admin menu entries from the domain navigation registry. |
| `Middag\Demo\Helpdesk\Shell\WordPress\Rest\RestMount` | REST registration | Registers the REST namespace `middag-helpdesk/v1` for the domain API controllers through the adapter's route registration, whose permission callback is the gate of FW-020. |
| `Middag\Demo\Helpdesk\Shell\WordPress\Cli\SeedUsersCommand` | WP-CLI command | Creates the test users and roles through WordPress's user API. |

### Host files without a class

These PHP and manifest files are the closed list of shell files that declare no class. `ShellClassesDeclaredTest` fails a PHP file under `shells/` that is neither here nor in a class row.

| File | Host reason |
|---|---|
| `shells/standalone/public/index.php` | The web entry: the `StandaloneApp::create()` call and `run()`. |
| `shells/standalone/bin/console` | The console entry: `StandaloneApp::console()`. |
| `shells/standalone/config/services.php` | The explicit bindings of the standalone ports: the password hasher use, the mail transport, the component context and the maintenance gate (FW-025, step 4). |
| `shells/standalone/hooks/subject-length.php` | A hookfile read by `DemoHookfileLoader`. |
| `shells/moodle/version.php`, `index.php`, `lib.php` | Moodle's plugin identity, entry script and callbacks. `lib.php` delegates to ids tagged `middag.host_entry`. |
| `shells/moodle/db/access.php`, `db/tasks.php`, `db/caches.php`, `db/install.xml` | Moodle's capability, task, cache and schema declarations. `db/tasks.php` is the hand-written file that returns the rows of the recurring-command projection (FW-008). |
| `shells/moodle/lang/en/local_middaghelpdesk.php`, `cli/seed.php` | Moodle's language file and the CLI script that calls `MoodleRoleSeeder`. |
| `shells/wordpress/middag-helpdesk.php`, `uninstall.php` | WordPress's plugin header with the one-line boot, and the uninstall script. |

### Provided by the adapter, never by a shell class

A shell has no row for any of these. The adapter package implements them and the conformance kit of FW-024 proves them.

| Concern | Moodle (`middag-io/moodle`) | WordPress (`middag-io/wordpress`) | Standalone (`middag-io/framework`) |
|---|---|---|---|
| `AuthenticatorInterface` | Moodle login, guest is not authenticated | `wp-login.php` user | `SessionAuthenticator` |
| `CapabilityCheckerInterface` | over `has_capability` with the requirement scope | over `current_user_can` | `SessionCapabilityChecker` |
| `CsrfTokenVerifierInterface` | sesskey, `AbstractCsrfTokenVerifier` | nonce, `AbstractCsrfTokenVerifier` | `SymfonyCsrfTokenVerifier` |
| Session | `HostSessionStorage` over the Moodle session | `HostSessionStorage` over user meta or a transient | Symfony native storage |
| Host transport and receiver | adhoc-task transport and receiver | Action Scheduler transport and receiver | Doctrine transport |
| Scheduler projection | task rows from the catalogue | Action Scheduler and WP-Cron | `schedule://default` |
| Schema, mail, cache, HTTP, translator | XMLDB, `MoodleMailTransport`, `MoodleMucAdapter`, the guarded HTTP client decorator, `MoodleTranslator` | `dbDelta()`, the WordPress mail, cache, HTTP and translator ports | DBAL, `symfony/mailer`, filesystem cache, the guarded HTTP client |

### Security per shell

| Point | Standalone | Moodle | WordPress |
|---|---|---|---|
| CSRF | `StandaloneApp` binds `SymfonyCsrfTokenVerifier`, and CSRF is on whenever there is a session, with or without a login (FW-021, FW-025). The anonymous login POST needs a token too. | The sesskey verifier of the adapter. A native form that posts `sesskey` is accepted. | The nonce verifier of the adapter, token id as the nonce action; `_wpnonce` and `X-WP-Nonce` are accepted. |
| Refusal | 403, code `csrf_token_mismatch` | the same | the same |
| Access gate | `AccessGate::decide()` through `RouteAccessListener`. A route without `#[Auth]` requires login (`AccessDefault::RequireLogin`); only `#[Auth(login: false)]` opens one. | The gate through the adapter listener, same declarations. | The gate in the REST permission callback and in the page listener, same declarations. |
| Capability mapping | The keys in the session attributes written at login are the domain keys. `SessionCapabilityChecker` grants a key only for an authenticated user and a system scope. | `MoodleCapabilityMap` maps every domain capability to `local/middaghelpdesk:<name>`; the scope comes from the requirement and a null scope denies. | `WordPressCapabilityMap` maps every domain capability to `middag_helpdesk_<name>`. |
| Login | `LoginController`, the form, the hasher and the `User` model. | Moodle's own login. | `wp-login.php`. |
| Password hasher | Bound by the composition, used by `LoginController` and `UserSeeder` only, with `verify($hashedPassword, $plainPassword)`. | none | none |

Four rules hold for every shell:

1. **No shell implements a security port.** No class under `shells/` implements `AuthenticatorInterface`, `CapabilityCheckerInterface` or `CsrfTokenVerifierInterface`. The standalone shell uses the framework's; the hosts use the adapter's.
2. **No shell checks access or CSRF by hand.** No class under `shells/` calls `has_capability`, `require_login`, `require_capability`, `confirm_sesskey`, `require_sesskey`, `current_user_can`, `wp_verify_nonce`, `check_admin_referer` or `check_ajax_referer`, and none disables CSRF with `#[Csrf(disabled: true)]`. A capability map only returns a name. `ShellHoldsNoSecurityCodeTest` reads these from the parser.
3. **Every domain capability is mapped.** `MoodleCapabilityMapTest` and `WordPressCapabilityMapTest` enumerate the capability definitions in `domain/Security/` and fail when one has no host capability, or when the host declaration (`db/access.php`, `CapabilityInstaller`) has a name the map does not use.
4. **An unmapped capability denies.** A domain capability the map does not know is a denial, never a grant, and the denial is logged with the key.
5. **The domain declares access in the closed form.** `DomainAccessDeclarationsTest` reads every file under `domain/` with the parser and fails on a controller route without an `#[Auth]` on its path, on `#[Auth(login: false)]` outside the public list (the help page controller and nothing else), on any `#[Csrf(disabled: true)]`, and on a capability named only by a definition class, which the standalone checker denies. The same rule keeps the three targets alike: a route that is public or token-exempt in the domain is public or token-exempt in the three hosts.

## Symfony/Laravel reference

**Symfony.** Symfony keeps a framework-owned part and an app-owned part, and the app-owned part holds the host-specific pieces. The application's own composition is its kernel: `Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait` (`framework-bundle/Kernel/MicroKernelTrait.php`), applied to the app's `Kernel` in `src/`. The authentication entry points belong to the app, not to the bundle: `Symfony\Component\Security\Http\Authenticator\AuthenticatorInterface` (`security-http/Authenticator/AuthenticatorInterface.php`, `supports()` at `:36`, `authenticate()` at `:51`, the same lines in 7.4 and 8.1) is implemented by the application, and `UserProviderInterface` (`security-core/User/UserProviderInterface.php`) is the app's user store. The password check is a component of its own, `Symfony\Component\PasswordHasher\PasswordHasherInterface` (`password-hasher/PasswordHasherInterface.php`, `hash()` at `:32`, `verify()` at `:37`, the same lines in 7.4 and 8.1), used by the code that stores or checks a password and by no other. Authorization goes through `AuthorizationCheckerInterface::isGranted()` (`security-core/Authorization/AuthorizationCheckerInterface.php:27`) with voters (`security-core/Authorization/Voter/VoterInterface.php`), so the decision point is one interface and the rules are the app's voters. The CSRF contract is `CsrfTokenManagerInterface` (`security-csrf/CsrfTokenManagerInterface.php`). The Doctrine transport (`doctrine-messenger/Transport/DoctrineTransport.php`) is the durable queue of an app that owns its database, and the Messenger `TransportInterface` (`messenger/Transport/TransportInterface.php`) is what a different queue implements. The mapping is: the shell class is the app's authenticator, voter and transport code behind framework contracts, and the domain is the app's controllers and handlers, which never name a concrete authenticator.

**Laravel.** Laravel splits the same concern between the framework and the application through guards and providers. `Illuminate\Contracts\Auth\Guard` (`Contracts/Auth/Guard.php`) and `UserProvider` (`Contracts/Auth/UserProvider.php`) are the contracts, `Illuminate\Auth\AuthManager` (`Auth/AuthManager.php`) selects the guard by configuration, and `Illuminate\Auth\EloquentUserProvider` (`Auth/EloquentUserProvider.php`) is the user store that owns the password check through `Illuminate\Hashing\HashManager` (`Hashing/HashManager.php`). Authorization is `Illuminate\Auth\Access\Gate` (`Auth/Access/Gate.php`), one decision point that every controller reaches. CSRF is one middleware, `Illuminate\Foundation\Http\Middleware\VerifyCsrfToken` (`Foundation/Http/Middleware/VerifyCsrfToken.php`), registered once for all routes. Queue drivers (`Queue/QueueServiceProvider.php`, `Queue/Queue.php`) are the replaceable host side of a job, and `Illuminate\Console\Scheduling\Schedule` (`Console/Scheduling/Schedule.php`) is the schedule that a host cron calls. A Laravel app swaps the guard, the user provider or the queue driver without touching the controllers, which is the role of the three shells.

Neither framework lets a controller bind its own CSRF check, its own gate or its own password verification. This record applies the same rule through a test: the three shells hold the host-specific bindings, and a shell class that checks security by hand fails the build.

## Deliberate exceptions

- **The standalone shell is larger than the host shells.** It holds the user store, the login, SQLite, the console and a showcase because the standalone app owns the process, and the table lists each of them with that reason. The Moodle and WordPress shells are smaller because the host and the adapter supply the same things.
- **A domain-owned interface for assets.** `UiAssetsInterface` is the one interface that `domain/` declares for a shell to implement. It is the only way to keep asset URLs out of the domain without a host symbol, and it has three implementations, so it is a port in the sense of FW-015 and not a shell class in `domain/`.
- **Frankenstyle classes in the Moodle shell.** Moodle requires `local_middaghelpdesk\task\...` and `local_middaghelpdesk\privacy\provider` by name, so those rows are outside `Middag\Demo\Helpdesk\Shell\Moodle\`. The test accepts the two namespaces for the Moodle folder and no other.
- **A capability map per host and none for the standalone shell.** The standalone shell stores the domain keys in the session, so its mapping is the identity and needs no class. A host has its own capability names and needs a map.
- **Two Data Mapper stories.** The framework has its own host-neutral `AbstractRepository` and `AbstractMapper` over the connection port (FW-013), which run in every host. The standalone-only item is the demo's direct Doctrine DBAL variant, kept to show a mapper over DBAL for an app that opens its own database. The domain uses neither: it uses `Model`.
- **Doctrine in a shell that no host runs.** The Data Mapper variants have one consumer, the showcase page. They are kept as the demonstration of a persistence style that the framework supports and the hosts do not, and they cost no host target anything.

## Tests that prove it

| Clause | Test | State |
|---|---|---|
| Every class under `shells/` has a row with a reason, every row has a class, in both directions | `tests/Architecture/ShellClassesDeclaredTest` (`everyShellClassHasARow`, `everyRowHasAClass`, `everyRowHasAReason`) | planned |
| A class in a namespace of another target, or a PHP file that is neither a row nor a listed host file, fails | `tests/Architecture/ShellClassesDeclaredTest` (`namespaceMatchesTheFolder`, `phpFilesWithoutAClassAreListed`) | planned |
| The test fails on its fixtures: an undeclared class, a row without a reason, a foreign namespace | `tests/Architecture/ShellClassesDeclaredTest` (`fixturesFail`, over `tests/Architecture/Fixtures/Shell/`) | planned |
| No shell class implements a security port or calls a host check or disables CSRF | `tests/Architecture/ShellHoldsNoSecurityCodeTest` (`noPortImplementation`, `noHostCheckCall`, `noCsrfOptOut`) | planned |
| The password hasher, a password column and `password_*` calls appear only in `shells/standalone/` | `tests/Architecture/PasswordHasherOnlyInStandaloneTest` | planned |
| Doctrine, DBAL, SQLite, the console and the capture transport appear only in `shells/standalone/` | `tests/Architecture/StandaloneOnlyStaysInStandaloneTest` | planned |
| `domain/` declares `UiAssetsInterface` and every shell has one implementation | `tests/Architecture/ShellClassesDeclaredTest` (`oneUiAssetsPerShell`) | planned |
| Standalone: login required by default, anonymous POST needs a token, a wrong password is refused, an unknown user answers as a wrong password, an over-long password is a 422, `verify()` takes the hash first | `tests/Shells/Standalone/StandaloneSecurityDefaultsTest` (`loginRequiredByDefault`, `anonymousPostNeedsToken`, `passwordVerifyOrder`, `unknownUserAndWrongPasswordAnswerTheSame`, `overlongPasswordIs422`) | planned |
| Standalone: the supervise capability is granted only to a user whose session carries the key | `tests/Shells/Standalone/StandaloneSecurityDefaultsTest` (`superviseNeedsTheSessionKey`) | planned |
| The domain declares access in the closed form: every route has `#[Auth]`, public routes are the listed ones, no CSRF opt-out, no capability by definition class alone | `tests/Architecture/DomainAccessDeclarationsTest` (`everyRouteDeclaresAccess`, `publicRoutesAreTheListedOnes`, `noCsrfOptOut`, `capabilityIsNamedByKey`) | planned |
| Moodle: every domain capability is mapped, `db/access.php` and the map agree, an unmapped key denies | `tests/Shells/Moodle/MoodleCapabilityMapTest` | planned |
| WordPress: every domain capability is mapped, `CapabilityInstaller` and the map agree, an unmapped key denies | `tests/Shells/WordPress/WordPressCapabilityMapTest` | planned |
| Moodle: the adhoc task keeps the failure semantics of FW-008 | `tests/Shells/Moodle/MessengerAdhocTaskTest` (extends `HostTaskFailureSemanticsConformanceTestCase`) | planned |
| The same scenarios hold on the three targets: a POST without a token is 403 `csrf_token_mismatch`, a user without the capability is refused, a guest is not logged in | `e2e/core/csrf-403.spec.ts`, `e2e/core/permission-denied.spec.ts`, `e2e/core/login-required.spec.ts` | planned |

## Consumer impact

- **Demo code.** The shell folders hold exactly the classes of the tables above and the files of the host-files table. A change that adds a shell class adds its row in the same pull request. The standalone shell has no composition class: `public/index.php` and `bin/console` call `StandaloneApp::create()`.
- **Standalone shell.** Login, the password `User`, SQLite, the Doctrine variants and the console stay in `shells/standalone/`. The domain reaches the user only through the authenticator port and the capability keys the session carries.
- **Moodle shell.** The plugin ships task and privacy classes that Moodle requires, a module with three port bindings, a capability map, a seeder, and the files of the host-files table. Login, sesskey and capability evaluation are the adapter's.
- **WordPress shell.** The plugin ships an activator, a capability installer, an admin menu, a REST mount, a WP-CLI seeder, a module with three port bindings and a capability map. Login, the nonce and capability evaluation are the adapter's.
- **middag-io/framework.** Nothing changes in the framework. The record uses FW-020, FW-021 and FW-025 as written.
- **middag-io/moodle and middag-io/wordpress.** Each adapter provides the ports of "Provided by the adapter" and the capability checker that reads the shell's capability map. A shell that needs another host class is a change of the adapter's record and of this one.
- **Reviewers.** A pull request that touches `shells/` is reviewed against the table: a new row needs a host reason that a reader can check, and a row that names no host fact is rejected.
