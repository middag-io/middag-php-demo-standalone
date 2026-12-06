---
title: 'Shell boundary: a closed table of the classes of each shell, each with its host reason'
status: accepted
date: 2026-12-04
last-updated: 2026-12-04
lang: en
domains: [demo, architecture, portability, security]
deciders: [leadership]
decision: 'Every class and class-less PHP file under shells/standalone, shells/moodle and shells/wordpress is a row of a closed table of this record with its host reason and the host or process calls it may make, and ShellClassesDeclaredTest fails anything without a row; the password-bearing user and hasher, SQLite, the console, the log directory and the capture transport exist only in the standalone shell; in every shell the access gate, the capability check and the CSRF check are the framework ports and the adapter implementations, every non-public route names a domain capability, capability maps are injective onto capabilities the plugin declares, and a compiled-container test per target proves the security bindings.'
related: [DEMO-001, FW-001, FW-006, FW-008, FW-011, FW-012, FW-013, FW-015, FW-016, FW-017, FW-018, FW-020, FW-021, FW-022, FW-023, FW-024, FW-025, 'middag-php-moodle:MDL-009', 'middag-php-moodle:MDL-023', 'middag-php-moodle:MDL-024', 'middag-php-moodle:MDL-026', 'middag-php-moodle:MDL-027', 'middag-php-moodle:MDL-028', 'middag-php-wordpress:WP-007', 'middag-php-wordpress:WP-008', 'middag-php-wordpress:WP-010', 'middag-php-wordpress:WP-011', 'middag-php-wordpress:WP-012']
enforced_by:
  tests: [tests/Architecture/ShellClassesDeclaredTest, tests/Architecture/ShellHoldsNoSecurityCodeTest, tests/Architecture/DomainAccessDeclarationsTest, tests/Architecture/PasswordHasherOnlyInStandaloneTest, tests/Architecture/StandaloneOnlyStaysInStandaloneTest, tests/Shells/Standalone/SecurityBindingsTest, tests/Shells/Standalone/StandaloneSecurityDefaultsTest, tests/Shells/Moodle/SecurityBindingsTest, tests/Shells/Moodle/CapabilityMapTest, tests/Shells/Moodle/MoodleLoginStateTest, tests/Shells/Moodle/AccessDeclarationsTest, tests/Shells/Moodle/MessengerAdhocTaskTest, tests/Shells/Moodle/ScheduledTaskRowsTest, tests/Shells/Moodle/TwoProductsOneSiteTest, tests/Shells/WordPress/AccessDeclarationsTest, tests/Shells/WordPress/SecurityBindingsTest, tests/Shells/WordPress/CapabilityMapTest, tests/Shells/WordPress/RestNonceTest, tests/Shells/WordPress/TwoProductsOneSiteTest]
  docs: [docs/decisions/DEMO-002-shell-boundary.md, shells/moodle/README.md, shells/wordpress/README.md]
---

# DEMO-002: Shell boundary: a closed table of the classes of each shell, each with its host reason

## Context

DEMO-001 puts the help-desk in one host-free `domain/` folder and runs it in three shells. The folder boundary only holds if the shells stay thin. A shell that grows a ticket rule, a second access check or a private copy of a domain class turns the "same app" claim into three apps that share a name.

The risk is concentrated in five places:

- **Login and password.** A product that owns its process owns its users and their passwords. A Moodle or WordPress plugin does not: the host owns the user, the login screen and the credential store. A password column, a hasher call or a login controller that reaches a host shell is a second, weaker login next to the host's.
- **Process ownership.** SQLite, a console, a log directory, a capture mail transport and a debug bar are valid when the app owns the process, the database, the cron, the logs and the mailer. In a host those belong to the host.
- **Access, capability and CSRF.** FW-020 and FW-021 fix one gate and one CSRF verifier port for all targets, and each host binds its own implementation. A shell file that checks a capability, changes the current user, verifies a token by itself or rebinds a port reopens the question the framework closed. A route that requires only a login means "staff" on the standalone app, where every account is an operator, and "every account" on Moodle and WordPress, where students and subscribers log in too.
- **Entries outside the kernel.** A host calls plugin code from callbacks, tasks, shortcodes and menus that no route covers. Each one is an entry the gate does not see unless the shell routes it there.
- **What ships.** A shell folder holds seeders, test helpers and local files next to production code. Whatever the build copies reaches every installed site.

DEMO-001 fixes what lives in `domain/` and what each shell owns. This record closes the list of classes and files of each shell, fixes what is standalone-only, and fixes the security rules that every shell follows.

## Decision

### The tables are closed

Every class, interface, trait and enum declared in a PHP file under `shells/standalone/`, `shells/moodle/` or `shells/wordpress/` is a row of a table of this record. A row has the fully qualified name, the kind, the host reason, the column "Calls" and the column "Shipped". A PHP or manifest file that declares no class is a row of the host-files table of its shell, with a host reason and its "Calls".

- **Host reason.** One sentence that names the host fact that forces the class into a shell: what the host or the owned process has that the framework has no port for, or which framework port or option the class binds. A reason that is empty or repeats the class name is invalid.
- **Calls.** The closed list of what the file may use from the refused lists of `DomainIsHostFreeTest` (DEMO-001: refused functions, constructs, superglobals and constants) and of host functions and static host methods (any function or static method declared by Moodle or WordPress). A call to a method named `login`, `logout`, `isGranted` or `isRequestValid` is part of "Calls" too. A file uses nothing outside its list.
- **Shipped.** Whether `bin/build-target` copies the file into the artifact. A file marked "no" is excluded by the build deny-list of DEMO-001.

`tests/Architecture/ShellClassesDeclaredTest` parses this record and every PHP file under `shells/` with `nikic/php-parser` and fails when:

- a declared class, or a class-less PHP file, has no row;
- a row has no class or file while its shell folder exists (the tables and the folders are equal, in both directions);
- a row has an invalid reason;
- a class sits in `shells/<target>/` under a namespace of another target, or a `src/` class is outside the shell namespace of its folder;
- a shell declares an anonymous class;
- a shell has not exactly one module, or a host shell has not exactly one product `Kernel` class.

A shell class is added by adding its row in the same change. A row is a change of this record. The Moodle and WordPress shells declare their classes, files and callbacks in the tables below, under the same rules.

### Rules for every shell

These rules bind the standalone table below and every host table added to this record.

1. **No shell implements security.** No class, anonymous class or file under `shells/` implements, extends, decorates or re-aliases `AuthenticatorInterface`, `CapabilityCheckerInterface`, `CsrfTokenVerifierInterface`, `AccessGate` or `RouteAccessListener`, and none removes or re-prioritises `RouteAccessListener` (FW-020, FW-025). The standalone shell uses the framework's implementations; the hosts use the adapter's.
2. **No shell calls a host check outside its row.** No PHP file under `shells/`, with or without a class, calls a function or static method that its row does not list under "Calls". Variable function calls, `call_user_func` and `call_user_func_array` with a string, variable method or static names and `new` on a variable are refused in every shell file. A row never lists an identity change (`wp_set_current_user`, `wp_set_auth_cookie`, `wp_signon`, `wp_authenticate`, `complete_user_login`, `authenticate_user_login`, `\core\session\manager::set_user()`, `::loginas()`) or a filter that routes around the checker (`user_has_cap`, `map_meta_cap`, `determine_current_user`, `rest_authentication_errors`, `nonce_life`), and no shell file holds one of these filter names as a string, so a row that lists `add_filter` does not open them.
3. **One caller of login.** `AuthenticatorInterface::login()` and `logout()` are called by the standalone `LoginController` only. No file under `domain/`, `shells/moodle/` or `shells/wordpress/` calls them.
4. **No opt-out outside login.** `#[Auth(login: false)]` under `shells/` appears on `LoginController` only. `#[Csrf(disabled: true)]` and `#[Cors]` appear nowhere under `shells/` or `domain/`.
5. **One shell listener before the gate.** The only shell listener on `kernel.request` is the standalone `MaintenanceListener`; it reads no request body and changes no stored state. The Inertia configuration is written by the framework's `InertiaRequestListener` from the `InertiaConfiguration` the shell supplies (FW-016), and no shell declares a listener of its own for it. No shell listener uses `kernel.controller`, `kernel.controller_arguments` or `kernel.view`.
6. **Host callbacks.** A host callback is code the host calls outside the HTTP kernel. The callbacks of a shell are a closed table of this record (callback, file, kind, what it reaches); a callback that is not in the table fails `ShellClassesDeclaredTest`. There are two kinds:
   - **user callbacks**, reached by a user request (a Moodle `lib.php` callback, a WordPress hook callback that renders or accepts input, a shortcode handler, an admin menu page): one that returns domain data or changes state calls `AccessGate::decide()` with the requirements that `AccessRequirementReader` reads from a named domain action (FW-020). A shortcode handler of `domain/Page/` carries its own `#[Auth]`, and its callback renders nothing for a caller who fails it;
   - **system callbacks**, run by the host with no user request (a scheduled or adhoc task, an Action Scheduler action, activation, upgrade, uninstall): they read no request input and run only commands that a gated route or a `#[RecurringCommand]` dispatched, and their row carries the kind "system". `uninstall.php` checks `WP_UNINSTALL_PLUGIN`. The WordPress schema upgrade runs in `Kernel::activate()` and at the boot of any request whose stored schema version is lower, under the upgrader's lock, and reads no request input (WP-012, items 44 and 45).

   No shell declares a Moodle `pluginfile` callback: attachments are served by the domain download route only. The attachment store of every target is a directory the web server does not serve (standalone `var/`, Moodle `moodledata`, WordPress a directory outside `wp-content/uploads` or one the shell protects and proves with a test); stored names are random and carry no client extension.
7. **Each composition writes its boot slots.** In the standalone shell the module's `boot()` resolves the domain's one `Middag\Demo\Helpdesk\Persistence\HelpdeskModelSlotBinder` (tagged `middag.host_entry`, FW-022; DEMO-001) and calls `bind()`. In a host shell the product `Kernel` names `HelpdeskModel` as its Model base, and the adapter's base kernel sets its connection, cast resolver and event dispatcher at the first boot (MDL-026, WP-011); the host module's `boot()` writes nothing. No shell imports a model, except the product `Kernel`'s `modelBase()`, which names the abstract `HelpdeskModel` only. Each shell supplies one `InertiaConfiguration` (DEMO-001, "One ui build"), and a host shell declares its own facade slot (FW-016, FW-022).
8. **Capability maps are injective and the plugin's own.** A host capability map is a bijection between the definitions of `domain/Security/` and the capabilities the shell declares, and every value carries the plugin prefix (`local/middaghelpdesk:`, `middag_helpdesk_`). No value is a core capability of the host. A domain capability the map does not know is a denial, never a grant, and the denial is logged with the key. A capability map only returns a name.
9. **Every capability key exists.** Every capability key named in an `#[Auth]` under `domain/` or `shells/`, and every key the standalone `UserSeeder` stores, is the key of a definition in `domain/Security/`.
10. **Nothing for test users ships.** Seeders of test users, seed commands and fixed passwords are marked "Shipped: no" and stay out of every artifact. No password is a constant: a seeder reads it from the environment or prints a generated one.
11. **Secrets stay out of the container and the tree.** A secret (webhook secret, DSN, password) reaches a service through `ConfigResolverInterface` or the `middag.standalone.options` service (FW-025, step 3), never as a container parameter and never in a tracked file. `config/services.php` reads no environment value into `setParameter()`.
12. **The bindings are proven on the compiled container.** For each target, `tests/Shells/<Target>/SecurityBindingsTest` compiles the composition and asserts that the ids of the three security ports resolve to exactly the framework class (standalone) or the adapter class (hosts), with no decorator, that `RouteAccessListener` is on `kernel.controller` at priority 128 and is the framework's class, that `AccessGate` is the framework's class, and that the access default is `RequireLogin`.
13. **No Moodle shell file calls `require_login()`.** `MoodleAuthenticator::check()` runs Moodle's own login check at system context with the redirect prevented, `require_login(null, false, null, false, true)`, and adds the second-factor refusal on a session entry (MDL-024, rules 5a and 9; MDL-026), so no row of the Moodle tables lists `require_login`. A public route never runs `check()` (MDL-024, rule 14), so `help.index` stays public on Moodle.

### Standalone-only code

The following exist only in `shells/standalone` and in no other folder.

| Item | Why it is standalone-only |
|---|---|
| The user entity with a password hash, its repository and mapper, the `standalone_users` table and the user seeder | The app that owns the process owns its users. Moodle and WordPress own the user and the credential store. |
| The login controller and the login form | The host owns the login screen and the login flow. |
| The password hasher binding and every call to it (`hash()`, `verify()`, `needsRehash()`) | Only the code that stores or checks a password needs a hasher. Only the standalone shell does. |
| SQLite, the DBAL connection from `databaseUrl` and the migration runner over it | The standalone composition opens its own database (FW-025). The hosts own theirs and install their schema by their own mechanism (DEMO-001, "What each shell owns"). |
| The console entry and its commands | `StandaloneApp::console()` (FW-025) exists only in the composition that owns the process. Moodle has its CLI scripts and tasks, WordPress has WP-CLI. |
| The log directory and its cleanup handler | A host logs through its own destination and owns no log directory of the plugin. |
| The capture mail transport and the debug bar | A host sends mail and shows its profiler through its own services. |
| The fault and coverage controllers and the worker ping | They prove the standalone runtime (error rendering, the outbox, the `@api` coverage, the worker). |

- **Password hasher.** `tests/Architecture/PasswordHasherOnlyInStandaloneTest` reads every PHP file under `domain/`, `shells/moodle/` and `shells/wordpress/` and fails when one references `Symfony\Component\PasswordHasher\`, calls `password_hash`, `password_verify`, `password_needs_rehash`, `password_get_info`, `crypt`, `sodium_crypto_pwhash*`, `wp_hash_password`, `wp_check_password`, `wp_set_password`, `hash_internal_user_password`, `validate_internal_user_password` or `update_internal_user_password`, declares a `#[Column]` named `password` or `password_hash`, or holds the string `standalone_users`. The scan reads names, calls, attributes and whole string literals: a function name split across concatenated strings (`'pass' . 'word_hash'`) and a password column named only in raw SQL are outside what it sees, and review covers them. A host test seeder may pass a plain test password to the host user API; it never hashes or compares one, and it is not shipped.
- **Standalone-only tokens.** `tests/Architecture/StandaloneOnlyStaysInStandaloneTest` reads every PHP file under `domain/`, `shells/moodle/` and `shells/wordpress/` and fails on any of these, each with a fixture: `Doctrine\`, `PDO`, the classes whose short name is `PdoConnectionAdapter` or starts with `Sqlite`, `Symfony\Component\Console\`, `#[AsCommand]`, `Middag\Framework\Runtime\`, the classes whose short name is `SessionAuthenticator` or `SessionCapabilityChecker`, an implementation of `Symfony\Component\Mailer\Transport\TransportInterface`, `Symfony\Component\Dotenv\`, and the string `standalone_users`.

### Standalone shell

Namespace `Middag\Demo\Helpdesk\Shell\Standalone\`, folder `shells/standalone/src/`. The composition is the one `StandaloneApp::create()` call of FW-025 in `shells/standalone/app.php`; the options are built there from `DemoEnv` and the classes below, and `config/services.php` holds only container definitions, loaded after discovery (FW-025, step 4). The shell has no composition class.

| Class | Kind | Host reason | Calls | Shipped |
|---|---|---|---|---|
| `Middag\Demo\Helpdesk\Shell\Standalone\HelpdeskStandaloneModule` | `AbstractModule` | The standalone composition lists it after `HelpdeskModule`: `build()` adds a `PhpFileLoader` and the domain catalogue files as `Translator` resources; `boot()` resolves the domain's `HelpdeskModelSlotBinder` and calls `bind()`. Only the owner of a composition writes its boot slots (FW-016). | none | yes |
| `Middag\Demo\Helpdesk\Shell\Standalone\Config\DemoEnv` | environment reader | The standalone process reads its configuration from the process environment and `.env` files, which only the app that owns the process has; a host has `ConfigResolverInterface`. | `getenv`, `$_ENV`, `$_SERVER` | yes |
| `Middag\Demo\Helpdesk\Shell\Standalone\Config\DemoComponentContext` | `HostComponentContextInterface` | Names the standalone component, its base path and asset version, which a host states for its own plugin (FW-015). | none | yes |
| `Middag\Demo\Helpdesk\Shell\Standalone\Maintenance\FlagFileMaintenanceGate` | `MaintenanceGateInterface` | The standalone app keeps its maintenance state in a flag file under `var/`, because no host holds it. | none | yes |
| `Middag\Demo\Helpdesk\Shell\Standalone\Http\MaintenanceListener` | `#[AsEventListener]` on `kernel.request`, priority 255 | The composition's own dispatcher is the only place to answer 503 from the maintenance gate before the session and the router (FW-025); it answers before the rate limiter on purpose, so a site in maintenance spends no limiter entry. It reads no request body and changes no state. | none | yes |
| `Middag\Demo\Helpdesk\Shell\Standalone\Hook\DemoHookfileLoader` | `HookfileLoaderInterface` | Hookfiles are a host mechanism (FW-015); the standalone app keeps its hookfiles in `shells/standalone/hooks/`. | `require` | yes |
| `Middag\Demo\Helpdesk\Shell\Standalone\Http\ErrorPageRenderer` | `ExceptionRendererInterface` | The `renderer` option of `create()`: the standalone error page, with no detail in a 500 unless debug is on (FW-025). | none | yes |
| `Middag\Demo\Helpdesk\Shell\Standalone\Http\InertiaHtmlPage` | none | The `inertia` option of `create()`: the asset version and the HTML document of a first visit, kept out of `app.php` so the composition stays the one call with its options. | none | yes |
| `Middag\Demo\Helpdesk\Shell\Standalone\Logging\LevelFilteringLogger` | PSR-3 logger | The `logger` option of `create()`, filtered by `LOG_LEVEL`; the composition wraps it in `RedactingLogger` (FW-025). | none | yes |
| `Middag\Demo\Helpdesk\Shell\Standalone\Logging\CleanLogsHandler` | `#[AsMessageHandler]` for the framework's `CleanLogsCommand` | Deletes old files of the standalone log directory, which exists only where the app owns the process. | none | yes |
| `Middag\Demo\Helpdesk\Shell\Standalone\Observability\DebugCollector` | response decorator | Renders the debug bar from the framework profile collector into standalone HTML; bound only when `debug` is true. | none | yes |
| `Middag\Demo\Helpdesk\Shell\Standalone\Entity\User` | entity (`EntityInterface`) | The standalone app owns its users: id, email, name, password hash and capability keys. | none | yes |
| `Middag\Demo\Helpdesk\Shell\Standalone\Persistence\UserRepository` | `AbstractRepository` | Finders over `standalone_users` (by email, by id); the standalone app owns the credential store. | none | yes |
| `Middag\Demo\Helpdesk\Shell\Standalone\Persistence\UserMapper` | `AbstractMapper` | Row to `User` and back for the standalone credential store. | none | yes |
| `Middag\Demo\Helpdesk\Shell\Standalone\Schema\UserTable` | `#[Table]` descriptor | The `standalone_users` table; a host owns its user table. | none | yes |
| `Middag\Demo\Helpdesk\Shell\Standalone\Http\LoginController` | controller, `#[Auth(login: false)]` on the class | The standalone app owns login (see "Standalone login"). | `AuthenticatorInterface::login()`, `logout()` | yes |
| `Middag\Demo\Helpdesk\Shell\Standalone\Form\LoginForm` | form | The form of the standalone login screen: the email field carries `#[Assert\Length(max: 254)]`, the password field `#[Assert\Length(max: PasswordHasherInterface::MAX_PASSWORD_LENGTH, countUnit: Length::COUNT_BYTES)]` (FW-023), so a long input is a 422 and never an exception. | none | yes |
| `Middag\Demo\Helpdesk\Shell\Standalone\Schema\DemoMigrationRunner` | `MigrationRunner` subclass (FW-017) | Installs and upgrades the domain `#[Table]` descriptors and `UserTable` on SQLite, the database the standalone app opens itself. | none | yes |
| `Middag\Demo\Helpdesk\Shell\Standalone\Mail\CaptureMailTransport` | Symfony mail `TransportInterface` | Writes each message to `var/mail/` for the standalone outbox, because the standalone app has no host mailer; `config/services.php` binds it as the transport under which the framework's `Mailer` is built (FW-023) only when `debug` is true or the environment is `test`, and it deletes captured files older than one day at each write. | none | yes |
| `Middag\Demo\Helpdesk\Shell\Standalone\Console\InstallCommand` | `#[AsCommand]` `install:db` | Creates the SQLite schema; it creates no login. Console commands exist only where the app owns the process. | none | yes |
| `Middag\Demo\Helpdesk\Shell\Standalone\Console\UserCreateCommand` | `#[AsCommand]` `user:create` | Creates one standalone login for an operator of an installed app: the password is read from a hidden prompt, and every capability key given must be a definition key. | none | yes |
| `Middag\Demo\Helpdesk\Shell\Standalone\Console\MigrateDiscoverCommand` | `#[AsCommand]` | Lists the `#[Table]` descriptors the SQLite migration runner would apply. | none | yes |
| `Middag\Demo\Helpdesk\Shell\Standalone\Console\DebugRequestCommand` | `#[AsCommand]`, `#[When('dev')]` | Replays a request through `StandaloneApp::handle()`, which only the composition that owns the process offers. | none | yes |
| `Middag\Demo\Helpdesk\Shell\Standalone\Console\SeedDemoCommand` | `#[AsCommand]` `seed:demo` | Runs the domain seeders and `UserSeeder` in the owned process; it refuses to run when `debug` is false. | none | no |
| `Middag\Demo\Helpdesk\Shell\Standalone\Seed\UserSeeder` | seeder | Creates the standalone logins (`agent`, `supervisor` and `plain`, the last with no capability key) with the composition's hasher; the password comes from `DEMO_USER_PASSWORD`, which it receives from `DemoEnv`, or is generated and printed once. Hosts create users with their own tools. | none | no |
| `Middag\Demo\Helpdesk\Shell\Standalone\Command\WorkerPingCommand` | command | A health probe for `messenger:consume`, which exists only where the app owns the process. | none | yes |
| `Middag\Demo\Helpdesk\Shell\Standalone\Command\WorkerPingCommandHandler` | `#[AsMessageHandler]` | Answers the probe inside the standalone worker; a host runs messages through its own task runner. | none | yes |
| `Middag\Demo\Helpdesk\Shell\Standalone\Http\FaultController` | controller, `#[When('dev')]`, `#[Auth]` with `helpdesk:supervise` | Routes that prove the standalone error renderer and outbox; registered only in `dev`, and each action answers 404 unless `DemoEnv` reports `DEMO_FAULT_MODE=1`. | none | no |
| `Middag\Demo\Helpdesk\Shell\Standalone\Http\CoverageController` | controller, `#[Auth]` with `helpdesk:supervise` | The `@api` coverage page of the standalone harness, read from `shells/standalone/coverage/`. | `require` | yes |

The standalone shell has no queue receiver and no scheduler projection: its durable transport is the Doctrine transport that `create()` builds from `transports`, drained by `messenger:consume`, and the scheduler transport `scheduler_default` is registered by the composition (FW-025, FW-008). It has no host callback: every entry passes through the kernel.

### Standalone host files without a class

| File | Host reason | Calls | Shipped |
|---|---|---|---|
| `shells/standalone/app.php` | Returns the one `StandaloneApp::create()` call; the only place the options are built, the `inertia` option included: an `InertiaConfiguration` with the manifest under `public/build`, the asset base URL `/build/` and the standalone mount id (FW-025, FW-016). | `require` | yes |
| `shells/standalone/public/index.php` | The web entry: requires `app.php` and calls `run()`; under the built-in server it serves an existing static file, read from `$_SERVER['REQUEST_URI']`; it loads only its own `vendor/` in the artifact and exits 1 when that is missing. | `require`, `$_SERVER`, `exit` | yes |
| `shells/standalone/bin/console` | The console entry: requires `app.php` and calls `console()->run()`; it loads only its own `vendor/` in the artifact and exits 1 when that is missing. | `require`, `exit` | yes |
| `shells/standalone/bin/debug.php` | A local debugging entry: requires `app.php` and calls `handle()` for a request given on the command line. | `require`, `$_SERVER` | no |
| `shells/standalone/config/services.php` | The explicit definitions of the standalone shell: the password hasher, the login rate limiter factory, the mail transport, the component context and the maintenance gate (FW-025, step 4). | none | yes |
| `shells/standalone/hooks/subject-length.php` | A hookfile read by `DemoHookfileLoader`. | none | yes |
| `shells/standalone/coverage/manifest.php`, `coverage/api.php` | The data of the coverage page; each returns an array, and the manifest requires `api.php`. | `require` | yes |
| `shells/standalone/composer.json`, `composer.lock` | The dependencies of the standalone artifact (DEMO-001). | none | yes |

### Host shells: what the adapter records fix

The composition root of a host shell is its product `Kernel`: `final class Kernel extends Middag\Moodle\Runtime\Kernel` (MDL-026) or `final class Kernel extends Middag\WordPress\Runtime\WpKernel` (WP-011), one per product (FW-016). Every entry file, callback and task calls a static method of that class, and the adapter's base kernel keeps one instance per product class, so a callback of the help-desk never reads the kernel of another framework-based product on the same site. Each shell names its own facade base and `HookFacade` subclass, uses the domain's `HelpdeskModel` as its Model base, and supplies its `InertiaConfiguration` to the framework's `InertiaRequestListener`, which only the serving product's main request runs (FW-016). The component context, the capability checker, the authenticator, the CSRF verifier, the session, the transports, the dump of the compiled container and the library version guard are the adapter's; neither shell has a row for them. The site runs one version of the `middag-io` libraries for every framework-based product, which the adapter's guard reports to administrators (FW-016).

Base classes and ports come from `middag-io/moodle` and `middag-io/wordpress`. `Kernel`, the Moodle `Bootstrap` and the facade bases carry `#[Exclude]`, so discovery of the shell's `src/` registers none of them.

### Moodle shell

Namespace `local_middaghelpdesk\` in `shells/moodle/classes/` for the classes Moodle loads by component name (tasks, the privacy provider), `Middag\Demo\Helpdesk\Shell\Moodle\` in `shells/moodle/src/` for the others. The capability map is the constant `Kernel::CAPABILITIES`: `helpdesk:access` to `local/middaghelpdesk:access` and `helpdesk:supervise` to `local/middaghelpdesk:supervise`.

| Class | Kind | Host reason | Calls | Shipped |
|---|---|---|---|---|
| `Middag\Demo\Helpdesk\Shell\Moodle\Kernel` | product kernel, `final class Kernel extends Middag\Moodle\Runtime\Kernel` | Moodle runs plugin code from entry scripts, `lib.php` callbacks and tasks that no kernel owns, and each of them calls a static method of the product's own kernel class (MDL-026). It names the component `local_middaghelpdesk`, `HelpdeskFacade`, `HelpdeskModel` and `Bootstrap::build(...)` as the builder, keeps the default empty `modulePlugins()`, and holds `CAPABILITIES`. | none | yes |
| `Middag\Demo\Helpdesk\Shell\Moodle\Bootstrap` | composition root | The consumer owns the build (FW-015, MDL-026). `build()` loads the dump through `MoodleContainerCache` or, on a cold boot, runs the order of MDL-026: the synthetic router; `FrameworkDefaults::register($builder, [HelpdeskHookFacade::class])`; the `MoodleCapabilityMap` definition from `Kernel::CAPABILITIES`; `MoodleBootstrap::configure()` with the failure table `local_middaghelpdesk_failed`; `registerInertia()` with the shell's `InertiaConfiguration`; `cache.app` over the area `app`; `HttpKernelFactory::register()`; `MessengerDefinitions::register()` and `MessengerConfigurator::configure()` with `async` on `moodle-adhoc://async` and `failed` on `moodle-failed://default`; `ServiceDiscovery` over `domain/` (`sourceDirectory: 'domain'`, the exclude of DEMO-001) and over `src/`; the module loader with `HelpdeskModule` then `HelpdeskMoodleModule`; the `middag.host_entry` tags; `checkFacadeSlots()`; `KernelPasses::register()` last; compile; dump under `$CFG->localcachedir`, never in the plugin directory. The `InertiaConfiguration` holds the manifest under the plugin's `ui/dist/`, the mount id `local-middaghelpdesk-app` and an HTML bootstrap closure that builds the asset URL when it renders, so the dump holds no site URL. | `new moodle_url()` | yes |
| `Middag\Demo\Helpdesk\Shell\Moodle\HelpdeskMoodleModule` | `AbstractModule` | The module the root lists after `HelpdeskModule`; its directory is the `src/` that discovery scans. `build()` decorates the bound `TranslatorInterface` with `HelpdeskDomainTranslator`. `boot()` writes nothing (rule 7). | none | yes |
| `Middag\Demo\Helpdesk\Shell\Moodle\Translation\HelpdeskDomainTranslator` | `TranslatorInterface` and `TranslationProbeInterface` decorator | `MoodleTranslator` reads any domain other than null, `messages` and `validators` as a component name (MDL-028, item 22), so `helpdesk` would name a component that does not exist. The decorator passes `helpdesk` as null, the plugin's own component, and every other domain unchanged. | none | yes |
| `Middag\Demo\Helpdesk\Shell\Moodle\Facade\HelpdeskFacade` | abstract facade base, `facadeSlot()` returns its own class | A host product never uses the default facade slot (FW-016, FW-022). The domain uses no facade; the base holds the product's slot. | none | yes |
| `Middag\Demo\Helpdesk\Shell\Moodle\Facade\HelpdeskHookFacade` | `HookFacade` in the `HelpdeskFacade` slot | The container binds `HookManagerInterface` for `domain/Hook/`, and a `HookFacade` left on the default slot is refused at the first boot (FW-016, FW-022). | none | yes |
| `Middag\Demo\Helpdesk\Shell\Moodle\Privacy\HelpdeskPrivacyRepository` | `PrivacyRepositoryInterface` | Moodle requires a privacy provider of a plugin that stores personal data, and the adapter delegates it to one repository (MDL-009): it lists, exports and deletes a user's tickets and comments through the domain repositories, at system context. | `context_system::instance()` | yes |
| `local_middaghelpdesk\privacy\provider` | `core_privacy` provider | Moodle's privacy API calls static methods of `classes/privacy/provider.php`; each calls the matching method of the adapter's `PrivacyProvider` with `Kernel::class` (MDL-009). | `require` | yes |
| `local_middaghelpdesk\task\messenger_adhoc_task` | `AbstractMessengerAdhocTask` | Moodle runs an adhoc task by its class under `classes/task/`. `kernelClass()` names `Kernel`; the base runs one envelope through the Worker with the failure semantics of FW-008 and MDL-027. The file requires the Composer autoloader, because cron loads it without `lib.php`. | `require` | yes |
| `local_middaghelpdesk\task\sweep_sla_task` | `AbstractRecurringCommandTask` | Moodle runs a scheduled task by its class, named by its row in `db/tasks.php`. `commandClass()` is `SweepSlaCommand`, and `execute()` dispatches it from `RecurringCommandCatalog` (MDL-027, item 18). | `require`, `get_string` | yes |
| `local_middaghelpdesk\task\remind_stale_tickets_task` | `AbstractRecurringCommandTask` | The same, for `RemindStaleTicketsCommand`. | `require`, `get_string` | yes |

Log cleanup has no Moodle task: it is standalone-only. The attachment store is the adapter's filesystem under `moodledata`.

### Moodle host files without a class

| File | Host reason | Calls | Shipped |
|---|---|---|---|
| `shells/moodle/version.php` | Moodle's plugin identity: component, version and the 4.5 floor. | `defined`, `die` | yes |
| `shells/moodle/index.php` | The one entry script: requires Moodle's `config.php` and the Composer autoloader and calls `Kernel::handle('/local/middaghelpdesk/index.php')` (MDL-023). | `require` | yes |
| `shells/moodle/lib.php` | Requires the Composer autoloader at file scope, which boots nothing, and declares the two callbacks of "Moodle host callbacks". It declares no `pluginfile` function. | `require`, `defined`, `die`, `get_string`, `new moodle_url()` | yes |
| `shells/moodle/db/access.php` | The two capabilities, with the context level, type, risk bits and archetype of "Default grants". | `defined`, `die` | yes |
| `shells/moodle/db/tasks.php` | Requires the Composer autoloader and returns `ScheduledTaskProjection::row()` of each scheduled task class (MDL-027, item 20); it boots no kernel. | `require`, `defined`, `die` | yes |
| `shells/moodle/db/caches.php` | The MUC area `app` of `cache.app` (MDL-026, MDL-028). | `defined`, `die` | yes |
| `shells/moodle/db/install.xml` | The tables of the `#[Table]` descriptors, kept with the XMLDB editor, and the failure table `local_middaghelpdesk_failed` (MDL-027, item 28), the one table without a descriptor, on the allow-list of `SchemaParityTest`. | none | yes |
| `shells/moodle/db/upgrade.php` | `xmldb_local_middaghelpdesk_upgrade()`: the schema steps of a version bump through Moodle's DDL manager. It boots no kernel (MDL-026). | `defined`, `die`, `global`, `upgrade_plugin_savepoint` | yes |
| `shells/moodle/strings/en.php` | Returns the host strings that are not catalogue ids: the plugin name, the capability names, the task names and the privacy metadata. `bin/build-target` writes them with the catalogue into the generated `lang/en/local_middaghelpdesk.php`. | none | no |
| `shells/moodle/cli/seed.php` | Creates the E2E test users and a test role that holds `local/middaghelpdesk:access` only. Its first statement is `define('CLI_SCRIPT', true)`; it reads the password from `DEMO_USER_PASSWORD` and holds no password. | `define`, `require`, `getenv`, `user_create_user`, `create_role`, `assign_capability`, `role_assign`, `context_system::instance()` | no |
| `shells/moodle/composer.json`, `composer.lock` | The dependencies of the Moodle artifact: the framework, the ui package and `middag-io/moodle` (DEMO-001). | none | yes |

The language file `lang/en/local_middaghelpdesk.php` is a build output (DEMO-001, "Translations") and has no row.

### Moodle host callbacks

| Callback | File | Kind | What it reaches |
|---|---|---|---|
| `local_middaghelpdesk_extend_navigation()` | `lib.php` | user | `HostCallback::forInterfaceCallback()` around `Kernel::decideForAction()` on the ticket list action of `TicketController`; only on `Granted` it adds one node to the ticket list. A failed boot returns the neutral value (MDL-024, rule 25; MDL-026). |
| `local_middaghelpdesk_status_checks()` | `lib.php` | system | Returns `new MoodleLibraryVersionCheck(Kernel::class)`; boots no kernel and returns no domain data (MDL-026). |
| `messenger_adhoc_task::execute()`, `sweep_sla_task::execute()`, `remind_stale_tickets_task::execute()` | `classes/task/` | system | The adapter's task bases; a failed boot rethrows (MDL-027). |
| the privacy provider's static methods | `classes/privacy/provider.php` | system | `PrivacyProvider` and `HelpdeskPrivacyRepository` (MDL-009). |
| `xmldb_local_middaghelpdesk_upgrade()` | `db/upgrade.php` | system | Moodle's DDL manager only. |

### WordPress shell

Namespace `Middag\Demo\Helpdesk\Shell\WordPress\` in `shells/wordpress/src/`, component `middag-helpdesk`, `middag_helpdesk_` where WordPress forbids a hyphen. The capability map is the constant `Kernel::CAPABILITIES`: `helpdesk:access` to `middag_helpdesk_access` and `helpdesk:supervise` to `middag_helpdesk_supervise`. Until the adapter takes a source directory and an exclude, the WordPress artifact carries the domain at `domain/src/` and its `composer.json` maps `Middag\Demo\Helpdesk\` there (pending item 1).

| Class | Kind | Host reason | Calls | Shipped |
|---|---|---|---|---|
| `Middag\Demo\Helpdesk\Shell\WordPress\Kernel` | product kernel, `final class Kernel extends Middag\WordPress\Runtime\WpKernel` | WordPress loads every active plugin in one process and calls plugin code from hooks; WP-011 gives each product a kernel class and owns the boot, the build order and the failure boundary. `product()` passes `WpProductOptions`: the main file, the component, the table prefix `middag_helpdesk_`, the schema version, `WpCapabilityMap(self::CAPABILITIES, own: RoleInstaller::registrar()->declared())`, the failure table `middag_helpdesk_failed` and the container directory `MIDDAG_HELPDESK_CONTAINER_DIR` when it is defined. It names `HelpdeskFacade`, `HelpdeskHookFacade`, `HelpdeskModel`, the `domain/Schema/` classes in `schemaClasses()`, the roots `domain/` and the plugin directory in `moduleDirectories()`, and the transports `async` (`wp-action-scheduler://default`) and `failed`. `services()` defines the `InertiaConfiguration` (pending item 2): the manifest under `ui/dist/`, the mount id that WP-011 derives from the component, and an HTML bootstrap closure that reads the asset URL when it renders. `hostEntries()` lists the shortcode handler ids of `domain/Page/`. `wire()` registers the entries and the user callbacks of "WordPress host callbacks". | `defined`, `MIDDAG_HELPDESK_CONTAINER_DIR`, `plugins_url` | yes |
| `Middag\Demo\Helpdesk\Shell\WordPress\HelpdeskWordPressModule` | `AbstractModule` | The module WP-011 loads from the shell's `src/` after `HelpdeskModule`. `build()` decorates the bound `TranslatorInterface` with `HelpdeskDomainTranslator`. `boot()` writes nothing (rule 7). | none | yes |
| `Middag\Demo\Helpdesk\Shell\WordPress\Translation\HelpdeskDomainTranslator` | `TranslatorInterface` and `TranslationProbeInterface` decorator | `WpTranslator` reads no domain but null, `messages`, `validators`, the text domain and its extra domains (WP-012, item 30), so `helpdesk` would never be translated. The decorator passes `helpdesk` as the text domain `middag-helpdesk` and every other domain unchanged. | none | yes |
| `Middag\Demo\Helpdesk\Shell\WordPress\Facade\HelpdeskFacade` | abstract facade base, `facadeSlot()` returns its own class | As in the Moodle shell (FW-016, FW-022). | none | yes |
| `Middag\Demo\Helpdesk\Shell\WordPress\Facade\HelpdeskHookFacade` | `HookFacade` in the `HelpdeskFacade` slot | As in the Moodle shell; `hookFacade()` names it and the build passes it to `FrameworkDefaults::register()` (WP-011, build step 2). | none | yes |
| `Middag\Demo\Helpdesk\Shell\WordPress\Security\RoleInstaller` | activation and uninstall callback | WordPress has no `db/access.php`: capabilities live on roles in the database. `install()`, on the activation hook beside `Kernel::activate()`, adds the role `middag_helpdesk_agent` and grants the capabilities of "Default grants" through the adapter's `CapabilityRegistrar`; `uninstall()` revokes them and removes the role. `registrar()` gives the map its `$own` list (WP-008, rule 8). It reads no request input. The second activation hook is pending item 4. | `add_role`, `remove_role` | yes |

The schema install and upgrade are the adapter's `WpSchemaUpgrader` over `schemaClasses()`, from `Kernel::activate()` and from boot step 3 on `plugins_loaded` when the stored version is lower (WP-011; WP-012, item 45); it also creates `middag_helpdesk_failed`. The admin menu is the adapter's `AdminRouteRegistrar`, which passes the mapped capability of each page's key to `add_menu_page()` and `add_submenu_page()` while the gate still decides (WP-008, rule 10). The REST routes are registered by `RestRouteAttributeRegistrar` under `middag-helpdesk/v1`, with `WpRestKernel::authorize()` as the permission callback (WP-008, rules 16 and 19). The recurring commands are projected by the adapter on Action Scheduler (WP-010); log cleanup is standalone-only. The attachment store is pending item 3.

### WordPress host files without a class

| File | Host reason | Calls | Shipped |
|---|---|---|---|
| `shells/wordpress/middag-helpdesk.php` | The plugin header and the `ABSPATH` guard (pending item 4 for the second activation hook). It requires the Composer autoloader and `vendor/woocommerce/action-scheduler/action-scheduler.php` at file scope, so Action Scheduler registers before `plugins_loaded` (WP-010), and hooks `Kernel::init` on `plugins_loaded`, `Kernel::activate` and `RoleInstaller::install` on activation and `Kernel::deactivate` on deactivation (WP-011). | `defined`, `exit`, `ABSPATH`, `require`, `add_action`, `register_activation_hook`, `register_deactivation_hook` | yes |
| `shells/wordpress/uninstall.php` | Checks `WP_UNINSTALL_PLUGIN`, requires the autoloader and calls `RoleInstaller::uninstall()` and `Kernel::uninstall()` (WP-011). | `defined`, `exit`, `WP_UNINSTALL_PLUGIN`, `require` | yes |
| `shells/wordpress/dev/seed-users.php` | Creates the E2E test users with the roles `middag_helpdesk_agent`, `administrator` and `subscriber`, run by the working-tree E2E job through `wp eval-file`; it reads the password from `DEMO_USER_PASSWORD` and holds no password. | `defined`, `exit`, `ABSPATH`, `getenv`, `wp_insert_user`, `get_user_by` | no |
| `shells/wordpress/composer.json`, `composer.lock` | The dependencies of the WordPress artifact: the framework, the ui package, `middag-io/wordpress` and `woocommerce/action-scheduler`, which `SweepSlaCommand`'s cron expression requires (WP-010, rule 30). The build's `--no-plugins` keeps Action Scheduler in `vendor/`. | none | yes |

The files under `languages/` are build outputs (DEMO-001, "Translations") and have no row.

### WordPress host callbacks

| Callback | File | Kind | What it reaches |
|---|---|---|---|
| `plugins_loaded` | `middag-helpdesk.php` | system | `Kernel::init()`: the boot of WP-011, with the schema upgrade of step 3. |
| `init` (priority 5), `rest_api_init`, `admin_menu` | `Kernel::wire()` | system | Registration only: `help.index` as a front route under `/middag-helpdesk` through `PublicRouteRegistrar`, the REST routes, and the admin menu with the main page on `helpdesk:access` and the agent panel on `helpdesk:supervise`. |
| `admin_init`, `template_redirect` | `Kernel::wire()` | user | `Kernel::handle()`, the admin and front entries (WP-007); the kernel's `RouteAccessListener` decides. REST routes are decided by `WpRestKernel::authorize()` and by that listener. |
| one shortcode `middag_helpdesk_<name>` per shortcode handler of `domain/Page/` | `Kernel::wire()` | user | `WpCallbackGate::isGranted()` on the handler's own action; an empty string on refusal (WP-008, rule 25). |
| activation | `middag-helpdesk.php` | system | `Kernel::activate()` and `RoleInstaller::install()`. |
| deactivation | `middag-helpdesk.php` | system | `Kernel::deactivate()`. |
| uninstall | `uninstall.php` | system | `RoleInstaller::uninstall()` and `Kernel::uninstall()`. |

The messenger and recurring hooks are registered by the adapter (WP-010) and are not shell callbacks.

### Pending on the WordPress adapter

Four points of the WordPress shell wait on `middag-io/wordpress`. Until the adapter provides each one, the shell uses the interim form below; when it does, the shell switches to the adapter's form in the same change that updates this record.

| # | Needed from the adapter | Interim form in the shell |
|---|---|---|
| 1 | A source directory and an exclude for each module root of `moduleDirectories()` (WP-011 reads `src/` only and takes no exclude) | The artifact carries the domain at `domain/src/`; the `#[Exclude]` markers alone keep the models, descriptors and seeders out of the container. |
| 2 | A named point where the product hands its `InertiaConfiguration` to `WpBootstrap` (WP-011) | `Kernel::services()` defines the `InertiaConfiguration`; it runs after `WpBootstrap::configure()` and wins (WP-011, build step 8). |
| 3 | A filesystem location the web server does not serve (WP-006 binds the uploads directory) | None: the WordPress shell stores no attachment until the adapter provides it, so the attachment routes refuse (or are not mounted) on WordPress until this item closes, and rule 6 stands. |
| 4 | A product hook in `Kernel::activate()` and `Kernel::uninstall()` | `RoleInstaller::install()` is a second activation hook of the main file, and `uninstall.php` calls `RoleInstaller::uninstall()`. |

### Pending on the Moodle adapter

One point of the Moodle shell waits on `middag-io/moodle`. Until the adapter provides it, the shell uses the interim form below; when it does, the shell switches to the adapter's form in the same change that updates this record.

| # | Needed from the adapter | Interim form in the shell |
|---|---|---|
| 1 | The Moodle adapter honours `$CFG->forcelogin` on a public route | With `forcelogin` on, `help.index` asks for login on Moodle; this difference has an entry in the E2E differences catalogue. |

### Provided by the adapter, never by a shell class

A shell has no row for any of these. The adapter package or the framework implements them, and the conformance kit of FW-024 proves them.

| Concern | Moodle (`middag-io/moodle`) | WordPress (`middag-io/wordpress`) | Standalone (`middag-io/framework`) |
|---|---|---|---|
| `AuthenticatorInterface` | `MoodleAuthenticator`. `check()` is true only when Moodle's own `require_login(null, false, null, false, true)` lets the user through at system context and the user is not guest, with the second factor checked on a session entry (MDL-024, rules 5a and 9). | `WpAuthenticator`: the logged-in WordPress user (WP-008). | `SessionAuthenticator` |
| `CapabilityCheckerInterface` | over `has_capability` with the requirement scope | over `current_user_can` | `SessionCapabilityChecker` |
| `CsrfTokenVerifierInterface` | sesskey, `AbstractCsrfTokenVerifier` | nonce, `AbstractCsrfTokenVerifier` | `SymfonyCsrfTokenVerifier` |
| Session | `HostSessionStorage` over the Moodle session | `HostSessionStorage` over user meta or a transient | Symfony native storage |
| Host transport and receiver | adhoc-task transport and receiver | Action Scheduler transport and receiver | Doctrine transport |
| Scheduler projection | task rows from the catalogue | Action Scheduler and WP-Cron | `schedule://default` |
| Connection and dialect | Moodle DML, `{table}` prefix (FW-017), plus the product part the shell configures | `$wpdb`, site prefix, plus the product part the shell configures | PDO from `databaseUrl`, no prefix |
| Schema, mail, cache, HTTP, translator | XMLDB, `MoodleMailTransport`, `MoodleMucAdapter`, the guarded HTTP client decorator, `MoodleTranslator` | `dbDelta()`, the WordPress mail, cache, HTTP and translator ports | DBAL, `symfony/mailer`, filesystem cache, the guarded HTTP client, Symfony `Translator` |

### Security per target

| Point | Standalone | Moodle | WordPress |
|---|---|---|---|
| CSRF | `StandaloneApp` binds `SymfonyCsrfTokenVerifier`, and CSRF is on whenever there is a session, with or without a login (FW-021, FW-025). The anonymous login POST and the logout POST need a token. | The sesskey verifier of the adapter. A native form that posts `sesskey` is accepted. | Page routes: the nonce action is `middag-helpdesk:<tokenId>` (`middag-helpdesk:middag` unless `#[Csrf(id:)]` sets another), sent as `_wpnonce` or `_token`. REST routes: the adapter's verifier checks the `wp_rest` action from `X-WP-Nonce` or `_wpnonce` and ignores the route's token id (WP-008, rule 12); no domain route names it. No other action validates. |
| Refusal | 403, code `csrf_token_mismatch` | the same | Page routes: the same. REST: a write with an invalid nonce gets WordPress core's 403 `rest_cookie_invalid_nonce`, and a write with no nonce is anonymous to core and gets the gate's login answer; both are entries of the E2E differences catalogue. |
| Access gate | `AccessGate::decide()` through `RouteAccessListener` (FW-020, FW-025). A route without `#[Auth]` requires login (`AccessDefault::RequireLogin`). | `AccessGate::decide()` through `RouteAccessListener` of the product's kernel, and through `Kernel::decideForAction()` for the user callback of `lib.php` (MDL-024, rule 25), with the same declarations. `$CFG->forcelogin` on a public route: see "Pending on the Moodle adapter". | `AccessGate::decide()` through `RouteAccessListener`, in the REST permission callback `WpRestKernel::authorize()` and through `WpCallbackGate` for shortcodes (WP-008), with the same declarations. |
| Capability mapping | The identity: the session holds the domain keys that `login()` stored; `SessionCapabilityChecker` grants a key only for an authenticated user at system scope. | `Kernel::CAPABILITIES` onto `local/middaghelpdesk:<name>` (rule 8), as the `MoodleCapabilityMap` of `MoodleCapabilityChecker` (MDL-026); a null scope denies. | `Kernel::CAPABILITIES` onto `middag_helpdesk_<name>` (rule 8), as the `WpCapabilityMap` of `WpCapabilityChecker`; a scope other than `system`/`0` denies (WP-008, rule 9). |
| Scope | No `#[Auth]` under `domain/` sets `context` or `instanceId`, and no definition of `domain/Security/` sets a context level other than system. | the same | the same |
| Capability freshness | The keys are read at login; a change of a user's keys takes effect at the next login. | Moodle evaluates each request. | WordPress evaluates each request. |
| Login | `LoginController`, the form, the hasher and the user repository. | Moodle's own login; no shell file calls `require_login()` (rule 13). | `wp-login.php`. |
| Password hasher | Bound in `config/services.php`, used by `LoginController` and `UserSeeder` only, with `verify($hashedPassword, $plainPassword)`. | No hashing and no verification; a test seeder, not shipped, hands a plain test password to the host user API. | the same |

### Default grants

Each capability is granted by default to these principals and to no other. A host role or a standalone user that is not listed has neither capability. A Moodle site administrator and a WordPress multisite super admin pass every capability check of their host, so they hold both.

| Capability | Standalone | Moodle (`db/access.php`) | WordPress (roles written at activation) |
|---|---|---|---|
| `helpdesk:access` | the seeded `agent` and `supervisor` users | `local/middaghelpdesk:access`: `contextlevel` system, `captype` write, `riskbitmask` `RISK_PERSONAL` and `RISK_SPAM` (it sends mail and webhooks and accepts uploads), archetype `manager` only | `middag_helpdesk_access`: `administrator` and the plugin role `middag_helpdesk_agent`, granted by `RoleInstaller` |
| `helpdesk:supervise` | the seeded `supervisor` user | `local/middaghelpdesk:supervise`: `contextlevel` system, `captype` write, `riskbitmask` `RISK_PERSONAL`, archetype `manager` only | `middag_helpdesk_supervise`: `administrator` only |
| No grant | the seeded `plain` user | `user` (authenticated user), `guest`, `frontpage`, `student`, `teacher`, `editingteacher`, `coursecreator` | `subscriber`, `contributor`, `author`, `editor` |

### Access declarations

`tests/Architecture/DomainAccessDeclarationsTest` builds the compiled routes of the standalone composition, and `tests/Shells/Moodle/AccessDeclarationsTest` and `tests/Shells/WordPress/AccessDeclarationsTest` build those of the installed host artifact, routes added by the shell included. Each reads them with `RouteAccessReport::fromRoutes()` (FW-020), the same data as `middag:routes:access --strict`, one row per route and method. It fails when:

- a route has the source `default`;
- a route has the `csrf` state `exempt`;
- the routes with access `public` are not exactly `help.index` (GET) on every target, plus `login.form` (GET), `login` (POST) and `logout` (POST) on the standalone target;
- a route that is not public has an access other than `login+capability`;
- a capability key of a route is not the key of a definition in `domain/Security/`.

A parser part reads the files of `domain/` and `shells/` for what the report cannot see: a listener under `domain/` whose event, named or inferred from the argument type, is not a domain event, a Model event of FW-013 or `kernel.response`, a class under `domain/` that implements `EventSubscriberInterface`, a shell listener outside rule 5, a `#[Cors]` under `domain/`, and an `#[Auth]` under `domain/` that sets a scope. A route that is public or token-exempt in the domain is therefore public or token-exempt in the three hosts, and no other route is.

### Standalone login

- `LoginController` serves `login.form` (GET), `login` (POST) and `logout` (POST only, so CSRF covers it under the class-level `#[Auth(login: false)]`).
- For an unknown email it runs `verify()` against a dummy hash that the bound hasher produced at boot, so its cost follows the hasher configuration, and an unknown user and a wrong password cost one hash each and get the same answer.
- It lower-cases the email and limits failed attempts with two keys, as Symfony's login throttling does: email plus client IP at 5 per minute, and client IP alone at 20 per minute, so nobody can lock a known account out from another address; an unknown email counts the same way. Both limiters are `symfony/rate-limiter` factories defined in `config/services.php`, answering 429 with `Retry-After`. The global limit of FW-025 still applies.
- After a success it rehashes the stored hash when `needsRehash()` is true, then calls `AuthenticatorInterface::login()` (FW-020, `login(int|string $userId, array $attributes)`) with the user id and the attributes `name`, `email` and `capabilities` only; the hash never leaves the repository. `SessionAuthenticator::login()` migrates the session and clears the CSRF storage (FW-020, FW-021).

## Symfony/Laravel reference

**Symfony.** Symfony keeps a framework-owned part and an app-owned part, and the app-owned part holds the host-specific pieces. The application's own composition is its kernel: `Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait` (`framework-bundle/Kernel/MicroKernelTrait.php`, 7.4.25 `:31`, 8.1.13 `:29`), applied to the app's `Kernel` in `src/`. The authentication entry points belong to the app, not to the bundle: `Symfony\Component\Security\Http\Authenticator\AuthenticatorInterface` (`security-http/Authenticator/AuthenticatorInterface.php`, `supports()` `:36`, `authenticate()` `:51`, identical in 7.4.25 and 8.1.13) is implemented by the application, and `UserProviderInterface` (`security-core/User/UserProviderInterface.php:34`, identical in 7.4.25 and 8.1.13) is the app's user store. The password check is a component of its own, `Symfony\Component\PasswordHasher\PasswordHasherInterface` (`password-hasher/PasswordHasherInterface.php`, `MAX_PASSWORD_LENGTH` `:25`, `hash()` `:32`, `verify()` `:37`, `needsRehash()` `:42`, identical in 7.4.25 and 8.1.13), used by the code that stores or checks a password and by no other. Login attempts are throttled by `LoginThrottlingListener` (`security-http/EventListener/LoginThrottlingListener.php:29`, `checkPassport()` `:45`) over `DefaultLoginRateLimiter` (`security-http/RateLimiter/DefaultLoginRateLimiter.php:36`), whose `getLimiters()` (`:63`) combines a global limiter keyed on the client network (`createGlobalLimiter()` `:71`) and a local one keyed on the case-folded username plus the client network (`createLocalLimiter()` `:76`); both files are identical in 7.4.25 and 8.1.13. Authorization goes through `AuthorizationCheckerInterface::isGranted()` (`security-core/Authorization/AuthorizationCheckerInterface.php:27`) with voters (`security-core/Authorization/Voter/VoterInterface.php:21`, `vote()` `:39`), identical in 7.4.25 and 8.1.13,, so the decision point is one interface and the rules are the app's voters. The CSRF contract is `CsrfTokenManagerInterface` (`security-csrf/CsrfTokenManagerInterface.php:19`, `isTokenValid()` `:56`). The Doctrine transport (`doctrine-messenger/Transport/DoctrineTransport.php:28`) is the durable queue of an app that owns its database, and the Messenger `TransportInterface` (`messenger/Transport/TransportInterface.php:20`) is what a different queue implements; these three lines are identical in 7.4.25 and 8.1.13. The mapping is: the shell class is the app's authenticator, user store and transport code behind framework contracts, and the domain is the app's controllers and handlers, which never name a concrete authenticator.

**Laravel.** Laravel splits the same concern between the framework and the application through guards and providers. In laravel/framework 13.45.0, `Illuminate\Contracts\Auth\Guard` (`Contracts/Auth/Guard.php:5`) and `UserProvider` (`Contracts/Auth/UserProvider.php:5`, `validateCredentials()` `:48`, `rehashPasswordIfRequired()` `:58`) are the contracts, `Illuminate\Auth\AuthManager` (`Auth/AuthManager.php:18`, `guard()` `:70`) selects the guard by configuration, and `Illuminate\Auth\EloquentUserProvider` (`Auth/EloquentUserProvider.php:11`, `validateCredentials()` `:148`, `rehashPasswordIfRequired()` `:169`) is the user store that owns the password check through `Illuminate\Hashing\HashManager` (`Hashing/HashManager.php:11`). `Illuminate\Auth\SessionGuard` (`Auth/SessionGuard.php:30`) runs `attempt()` (`:433`) and `validate()` (`:325`) inside `Illuminate\Support\Timebox::call()` (`Support/Timebox.php:27`; `:435` and `:327` in the guard, 200 000 microseconds by default, `:153`), returning early only on success, so a missing user and a wrong password take the same time; after a success it rehashes the password through `rehashPasswordIfRequired()` (`:444`, declared `:539`). Authorization is `Illuminate\Auth\Access\Gate` (`Auth/Access/Gate.php:21`, `check()` `:350`, `authorize()` `:390`), one decision point that every controller reaches. CSRF is one middleware, `PreventRequestForgery` (`Foundation/Http/Middleware/PreventRequestForgery.php:19`, `handle()` `:95`; `VerifyCsrfToken` extends it, `Foundation/Http/Middleware/VerifyCsrfToken.php:8`), registered once for all routes. Queue drivers (`Queue/QueueServiceProvider.php:28`, `Queue/Queue.php:36`) are the replaceable host side of a job, and `Illuminate\Console\Scheduling\Schedule` (`Console/Scheduling/Schedule.php:36`) is the schedule that a host cron calls. A Laravel app swaps the guard, the user provider or the queue driver without touching the controllers, which is the role of the three shells.

Neither framework lets a controller bind its own CSRF check, its own gate or its own password verification. This record applies the same rule through tests: the three shells hold the host-specific bindings, a shell file that checks security by hand fails the build, and the compiled container of each target is checked for the bindings themselves.

## Deliberate exceptions

- **The standalone shell is larger than the host shells.** It holds the user store, the login, SQLite, the console, the log cleanup and the harness proofs because the standalone app owns the process, and the table lists each of them with that reason. The Moodle and WordPress shells are smaller because the host and the adapter supply the same things.
- **One shell listener runs before the gate.** FW-025 lets the composition answer maintenance before the session, so `MaintenanceListener` runs before `RouteAccessListener`; rule 5 keeps it to answering 503, with no body read and no stored state. The framework's `InertiaRequestListener` also runs before the gate (FW-016), and no shell code is in it.
- **The maintenance answer precedes the rate limiter.** `MaintenanceListener` at 255 runs above the limiter at 252, so a site in maintenance answers every client and counts nobody.
- **Frankenstyle classes in the Moodle shell.** Moodle requires `local_middaghelpdesk\task\...` and `local_middaghelpdesk\privacy\provider` by name, so those classes are outside `Middag\Demo\Helpdesk\Shell\Moodle\`. The test accepts the two namespaces for the Moodle folder and no other.
- **The host shells keep no capability map class.** The map is the constant `Kernel::CAPABILITIES`, handed to the adapter's `MoodleCapabilityMap` or `WpCapabilityMap`, which enforce the bijection and refuse a core capability (MDL-026; WP-008, rule 8).
- **A capability map per host and none for the standalone shell.** The standalone shell stores the domain keys in the session, so its mapping is the identity and needs no class. A host has its own capability names and needs a map.
- **Standalone capabilities are fixed for the session.** `SessionCapabilityChecker` reads the keys that `login()` stored (FW-020), so a revoked key stays until the next login. A host evaluates its capabilities on every request.
- **Queued commands keep their author.** A command dispatched by a gated route runs later with that user's id and no new capability check, as the session rule does; a revocation between dispatch and handling does not stop it.
- **Harness proofs that do not ship.** The fault routes, the debug entry, the seed command and the user seeder are part of the standalone harness and of the E2E runs from the working tree, and are excluded from the artifact.

## Tests that prove it

Tests under `tests/Architecture/` and `tests/Shells/Standalone/` run on plain PHPUnit. Tests under `tests/Shells/Moodle/` run in the Moodle PHPUnit of the E2E image against the installed artifact, except the parser part of `CapabilityMapTest`, which runs on plain PHPUnit; `AccessDeclarationsTest` runs there against the installed artifact with the five assertions of "Access declarations". Tests under `tests/Shells/WordPress/` run under the WordPress test bootstrap against the installed artifact, with the same exception.

| Clause | Test | State |
|---|---|---|
| Every class and class-less PHP file under `shells/` has a row with a valid reason, "Calls" and "Shipped", every row has a class or file, in both directions | `tests/Architecture/ShellClassesDeclaredTest` (`everyShellClassHasARow`, `everyRowHasAClass`, `everyRowHasAReason`, `phpFilesWithoutAClassAreListed`) | coded |
| A class in a namespace of another target, an anonymous class, a shell without exactly one module, or a host shell without exactly one product `Kernel` fails; every callback row has the kind "user" or "system" | `tests/Architecture/ShellClassesDeclaredTest` (`namespaceMatchesTheFolder`, `noAnonymousClass`, `oneModulePerShellAndOneKernelPerHost`, `callbackKindIsStated`) | planned |
| Every host callback is a row of the shell's callback table | `tests/Architecture/ShellClassesDeclaredTest` (`hostCallbacksAreListed`) | planned |
| The test fails on its fixtures: an undeclared class, a row without a reason, a foreign namespace, an anonymous class | `tests/Architecture/ShellClassesDeclaredTest` (`fixturesFail`, over `tests/Architecture/Fixtures/Shell/`) | coded |
| No shell file implements, extends, decorates or re-aliases a security port, `AccessGate` or `RouteAccessListener`; no call outside the row's "Calls"; no dynamic call; `login()` and `logout()` only in `LoginController`; no `#[Auth(login: false)]` outside it; no `#[Csrf(disabled: true)]` or `#[Cors]`; no shell listener outside rule 5 | `tests/Architecture/ShellHoldsNoSecurityCodeTest` (`noPortImplementationOrDecoration`, `callsStayInTheRowList`, `noDynamicCall`, `loginOnlyInLoginController`, `noOptOutOutsideLogin`, `shellListenersAreTheListedOnes`, `fixturesFail`) | coded |
| The password hasher, password functions, a password column and the `standalone_users` table appear only in `shells/standalone/` | `tests/Architecture/PasswordHasherOnlyInStandaloneTest` | coded |
| The standalone-only tokens appear only in `shells/standalone/`, each with a fixture | `tests/Architecture/StandaloneOnlyStaysInStandaloneTest` | coded |
| Standalone: over the compiled routes of the standalone composition, no `default` source, no `exempt` CSRF, the public routes are exactly the listed ones, every other route is `login+capability`, every key is a definition | `tests/Architecture/DomainAccessDeclarationsTest` (`noDefaultSource`, `noCsrfExempt`, `publicRoutesAreTheListedOnes`, `everyProtectedRouteNamesACapability`, `everyCapabilityKeyIsADefinition`) | coded |
| Moodle and WordPress: the same checks over the compiled routes of each host composition | `tests/Shells/Moodle/AccessDeclarationsTest`, `tests/Shells/WordPress/AccessDeclarationsTest` | planned |
| No domain listener before the gate, no `#[Cors]` in `domain/` and no scope in a domain `#[Auth]` | `tests/Architecture/DomainAccessDeclarationsTest` (`noKernelListenerBeforeTheGate`, `noEventSubscriberInDomain`, `noCorsInDomain`, `noScopeInDomainAuth`) | coded |
| Standalone: the three port ids resolve to the framework classes with no decorator; `RouteAccessListener` is on `kernel.controller` at 128; `AccessGate` and the listener are the framework's classes; the access default is `RequireLogin` | `tests/Shells/Standalone/SecurityBindingsTest` | coded |
| Moodle: the three port ids resolve to the adapter classes with no decorator; `RouteAccessListener` is on `kernel.controller` at 128; `AccessGate` and the listener are the framework's classes; the access default is `RequireLogin` | `tests/Shells/Moodle/SecurityBindingsTest` | planned |
| WordPress: the three port ids resolve to the adapter classes with no decorator; `RouteAccessListener` is on `kernel.controller` at 128; `AccessGate` and the listener are the framework's classes; the access default is `RequireLogin` | `tests/Shells/WordPress/SecurityBindingsTest` | planned |
| Standalone: login required by default; the anonymous login POST and the logout POST need a token; `logout` is POST only; a wrong password is refused; an unknown user answers as a wrong password and still runs one `verify()`; repeated failures are 429; the IP limiter is consumed before the email and IP one, and a refused IP never touches it; an over-long password or email is 422; `verify()` takes the hash first; a hash that needs it is rehashed; only `name`, `email` and `capabilities` reach `login()`. Partial coverage: the tests send sequential requests in one process, so parallel attempts racing the limiter lock are not exercised; an unknown user is shown to cost one `verify()` like a known one, but response time is not measured; the reset of both limiters after a successful login (kept for parity with Symfony) is not asserted; session id renewal on login is the framework authenticator's and is not tested here | `tests/Shells/Standalone/StandaloneSecurityDefaultsTest` (`loginRequiredByDefault`, `anonymousPostNeedsToken`, `logoutIsPostOnly`, `passwordVerifyOrder`, `unknownUserAndWrongPasswordAnswerTheSame`, `unknownUserStillRunsOneVerify`, `repeatedFailuresAre429`, `theIpLimiterIsConsumedFirst`, `overlongPasswordIs422`, `overlongEmailIs422`, `rehashWhenNeeded`, `loginAttributesHoldNoHash`) | coded, partial |
| Standalone: `helpdesk:supervise` is granted only to a user whose session carries the key; every key `UserSeeder` stores is a definition key; a key change applies at the next login | `tests/Shells/Standalone/StandaloneSecurityDefaultsTest` (`superviseNeedsTheSessionKey`, `seededKeysAreDefinitions`, `capabilityChangeAppliesAtNextLogin`) | coded |
| Standalone: `install:db` creates no login; `seed:demo` refuses when `debug` is false; no seeded password is a constant; no compiled container parameter holds a DSN or a secret | `tests/Shells/Standalone/StandaloneSecurityDefaultsTest` (`installCreatesNoLogin`, `seedRefusesWithoutDebug`, `noPasswordConstant`, `noSecretInContainerParameters`) | coded |
| Moodle: the map is a bijection between the definitions and `db/access.php`, every value starts with `local/middaghelpdesk:`, no value is a core capability, the archetypes and risk bits match "Default grants"; an unmapped key denies and is logged | `tests/Shells/Moodle/CapabilityMapTest` | planned |
| WordPress: the map is a bijection between the definitions and the capabilities written at activation, every value starts with `middag_helpdesk_`, no value is a core capability, the roles match "Default grants"; an unmapped key denies and is logged | `tests/Shells/WordPress/CapabilityMapTest` | planned |
| Moodle: a pending second factor, a forced password change, an unaccepted site policy, a user not fully set up and a user suspended during the session each give "login required"; no shell file calls `require_login()` | `tests/Shells/Moodle/MoodleLoginStateTest` | planned |
| Moodle: the adhoc task keeps the failure semantics of FW-008 | `tests/Shells/Moodle/MessengerAdhocTaskTest` (extends `HostTaskFailureSemanticsConformanceTestCase`) | planned |
| Moodle: the rows of `db/tasks.php` are the entries of `RecurringCommandCatalog::all()`, one task class per recurring command | `tests/Shells/Moodle/ScheduledTaskRowsTest` | planned |
| WordPress: a cookie REST write without the `wp_rest` nonce, or with the page action `middag-helpdesk:middag`, is refused; with `wp_rest` it reaches the gate | `tests/Shells/WordPress/RestNonceTest` | planned |
| Moodle and WordPress: the help-desk and a second framework-based fixture product on one site each serve a page and a callback in one request with their own kernel, slots, gate and capability map | `tests/Shells/Moodle/TwoProductsOneSiteTest`, `tests/Shells/WordPress/TwoProductsOneSiteTest` | planned |
| Moodle: over the routes of the installed artifact, the five assertions of "Access declarations" hold | `tests/Shells/Moodle/AccessDeclarationsTest` | planned |
| WordPress: over the routes of the installed artifact, the REST mount included, the five assertions of "Access declarations" hold | `tests/Shells/WordPress/AccessDeclarationsTest` | planned |
| The same scenarios hold on the three targets: a POST without a token on a page route is 403 `csrf_token_mismatch`, a user without the capability is refused, a host account with no help-desk capability gets 403 on `/tickets`, a guest is not logged in | `e2e/core/csrf-403.spec.ts`, `e2e/core/permission-denied.spec.ts`, `e2e/core/plain-account-denied.spec.ts`, `e2e/core/login-required.spec.ts` | planned |
| On standalone and Moodle (WordPress joins when pending item 3 closes, with an entry in the differences catalogue), the stored path of an uploaded attachment answers 403 or 404 when fetched directly, without the download route | `e2e/core/attachment-direct-url.spec.ts` | planned |

## Consumer impact

- **Demo code.** The shell folders hold exactly the classes and files of the tables of this record. A change that adds a shell class or file adds its row, with its reason, "Calls" and "Shipped", in the same pull request. The standalone shell has no composition class: `app.php` holds the one `StandaloneApp::create()` call.
- **Standalone shell.** Login, the password-bearing user, SQLite, the console, the log cleanup and the capture transport stay in `shells/standalone/`. The domain reaches the user only through the authenticator port and the capability keys the session carries. The installed standalone app has no demo login: `seed:demo` exists only in the working tree.
- **Moodle shell.** The plugin ships its product `Kernel` and `Bootstrap`, a module, a translator decorator, a facade base and hook facade, a privacy repository, the task and privacy classes Moodle requires, and the host files of its table. Its test seeder `cli/seed.php` is not shipped. Login, the sesskey, capability evaluation, the component context and the dump are the adapter's.
- **WordPress shell.** The plugin ships its product `Kernel`, a module, a translator decorator, a facade base and hook facade, `RoleInstaller`, the main file and `uninstall.php`. Its test seeder `dev/seed-users.php` is not shipped. Login, the nonce, capability evaluation, the schema upgrade, the admin menu, the REST registration and the recurring projection are the adapter's.
- **middag-io/framework.** Nothing changes in the framework. The record uses FW-013, FW-016, FW-020, FW-021, FW-022 and FW-025 as written.
- **middag-io/moodle and middag-io/wordpress.** Each adapter provides the base kernel, the ports of "Provided by the adapter" and the capability checker over the map the shell's `Kernel` supplies (MDL-026, WP-011). Each adapter's dialect accepts the product part of the table prefix from the shell (FW-017). A shell that needs another host class is a change of the adapter's record and of this one.
- **Reviewers.** A pull request that touches `shells/` is reviewed against the tables: a new row needs a host reason that a reader can check and the smallest "Calls" list that works, and a row that names no host fact is rejected.
