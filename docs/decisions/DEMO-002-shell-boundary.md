---
title: 'Shell boundary: a closed table of the classes of each shell, each with its host reason'
status: accepted
date: 2026-12-04
last-updated: 2026-12-04
lang: en
domains: [demo, architecture, portability, security]
deciders: [leadership]
decision: 'Every class and class-less PHP file under shells/standalone, shells/moodle and shells/wordpress is a row of a closed table of this record with its host reason and the host or process calls it may make, and ShellClassesDeclaredTest fails anything without a row; the password-bearing user and hasher, SQLite, the console, the log directory and the capture transport exist only in the standalone shell; in every shell the access gate, the capability check and the CSRF check are the framework ports and the adapter implementations, every non-public route names a domain capability, capability maps are injective onto capabilities the plugin declares, and a compiled-container test per target proves the security bindings.'
related: [DEMO-001, FW-001, FW-006, FW-008, FW-011, FW-012, FW-013, FW-015, FW-016, FW-017, FW-018, FW-020, FW-021, FW-022, FW-023, FW-024, FW-025]
enforced_by:
  tests: [tests/Architecture/ShellClassesDeclaredTest, tests/Architecture/ShellHoldsNoSecurityCodeTest, tests/Architecture/DomainAccessDeclarationsTest, tests/Architecture/PasswordHasherOnlyInStandaloneTest, tests/Architecture/StandaloneOnlyStaysInStandaloneTest, tests/Shells/Standalone/SecurityBindingsTest, tests/Shells/Standalone/StandaloneSecurityDefaultsTest, tests/Shells/Moodle/SecurityBindingsTest, tests/Shells/Moodle/CapabilityMapTest, tests/Shells/Moodle/MoodleLoginStateTest, tests/Shells/Moodle/AccessDeclarationsTest, tests/Shells/WordPress/AccessDeclarationsTest, tests/Shells/WordPress/SecurityBindingsTest, tests/Shells/WordPress/CapabilityMapTest]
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
- a shell has not exactly one module and one `InertiaConfigurationListener`.

A shell class is added by adding its row in the same change. A row is a change of this record. The Moodle and WordPress shells declare their classes and files in tables of this record, under the rules below; each host table is added to this record before the first class of that shell is merged.

### Rules for every shell

These rules bind the standalone table below and every host table added to this record.

1. **No shell implements security.** No class, anonymous class or file under `shells/` implements, extends, decorates or re-aliases `AuthenticatorInterface`, `CapabilityCheckerInterface`, `CsrfTokenVerifierInterface`, `AccessGate` or `RouteAccessListener`, and none removes or re-prioritises `RouteAccessListener` (FW-020, FW-025). The standalone shell uses the framework's implementations; the hosts use the adapter's.
2. **No shell calls a host check outside its row.** No PHP file under `shells/`, with or without a class, calls a function or static method that its row does not list under "Calls". Variable function calls, `call_user_func` and `call_user_func_array` with a string, variable method or static names and `new` on a variable are refused in every shell file. A row never lists an identity change (`wp_set_current_user`, `wp_set_auth_cookie`, `wp_signon`, `wp_authenticate`, `complete_user_login`, `authenticate_user_login`, `\core\session\manager::set_user()`, `::loginas()`) or a filter that routes around the checker (`user_has_cap`, `map_meta_cap`, `determine_current_user`, `rest_authentication_errors`, `nonce_life`), and no shell file holds one of these filter names as a string, so a row that lists `add_filter` does not open them.
3. **One caller of login.** `AuthenticatorInterface::login()` and `logout()` are called by the standalone `LoginController` only. No file under `domain/`, `shells/moodle/` or `shells/wordpress/` calls them.
4. **No opt-out outside login.** `#[Auth(login: false)]` under `shells/` appears on `LoginController` only. `#[Csrf(disabled: true)]` and `#[Cors]` appear nowhere under `shells/` or `domain/`.
5. **Two listeners before the gate.** The shell listeners on `kernel.request` are the shell's `InertiaConfigurationListener` and, in the standalone shell, `MaintenanceListener`. Neither reads the request body nor changes stored state. No shell listener uses `kernel.controller`, `kernel.controller_arguments` or `kernel.view`.
6. **Host callbacks.** A host callback is code the host calls outside the HTTP kernel. The callbacks of a shell are a closed table of this record (callback, file, kind, what it reaches); a callback that is not in the table fails `ShellClassesDeclaredTest`. There are two kinds:
   - **user callbacks**, reached by a user request (a Moodle `lib.php` callback, a WordPress hook callback that renders or accepts input, a shortcode handler, an admin menu page): one that returns domain data or changes state calls `AccessGate::decide()` with the requirements that `AccessRequirementReader` reads from a named domain action (FW-020). A shortcode handler of `domain/Page/` carries its own `#[Auth]`, and its callback renders nothing for a caller who fails it;
   - **system callbacks**, run by the host with no user request (a scheduled or adhoc task, an Action Scheduler action, activation, upgrade, uninstall): they read no request input and run only commands that a gated route or a `#[RecurringCommand]` dispatched, and their row carries the kind "system". `uninstall.php` checks `WP_UNINSTALL_PLUGIN`, and the WordPress schema upgrade runs on an administrator's request, never on a visitor's.

   No shell declares a Moodle `pluginfile` callback: attachments are served by the domain download route only. The attachment store of every target is a directory the web server does not serve (standalone `var/`, Moodle `moodledata`, WordPress a directory outside `wp-content/uploads` or one the shell protects and proves with a test); stored names are random and carry no client extension.
7. **Each shell writes its boot slots.** The shell module's `boot()` resolves the domain's one `Middag\Demo\Helpdesk\Persistence\HelpdeskModelSlotBinder` (tagged `middag.host_entry`, FW-022; DEMO-001) and calls `bind()`, and no shell imports a model, so the `HelpdeskModel` slot is written by the composition of each target (FW-016, kind A). The shell's `InertiaConfigurationListener` writes the Inertia configuration (DEMO-001, "One ui build").
8. **Capability maps are injective and the plugin's own.** A host capability map is a bijection between the definitions of `domain/Security/` and the capabilities the shell declares, and every value carries the plugin prefix (`local/middaghelpdesk:`, `middag_helpdesk_`). No value is a core capability of the host. A domain capability the map does not know is a denial, never a grant, and the denial is logged with the key. A capability map only returns a name.
9. **Every capability key exists.** Every capability key named in an `#[Auth]` under `domain/` or `shells/`, and every key the standalone `UserSeeder` stores, is the key of a definition in `domain/Security/`.
10. **Nothing for test users ships.** Seeders of test users, seed commands and fixed passwords are marked "Shipped: no" and stay out of every artifact. No password is a constant: a seeder reads it from the environment or prints a generated one.
11. **Secrets stay out of the container and the tree.** A secret (webhook secret, DSN, password) reaches a service through `ConfigResolverInterface` or the `middag.standalone.options` service (FW-025, step 3), never as a container parameter and never in a tracked file. `config/services.php` reads no environment value into `setParameter()`.
12. **The bindings are proven on the compiled container.** For each target, `tests/Shells/<Target>/SecurityBindingsTest` compiles the composition and asserts that the ids of the three security ports resolve to exactly the framework class (standalone) or the adapter class (hosts), with no decorator, that `RouteAccessListener` is on `kernel.controller` at priority 128 and is the framework's class, that `AccessGate` is the framework's class, and that the access default is `RequireLogin`.
13. **The Moodle login fallback is for protected routes only.** When the Moodle table uses the fallback of "Provided by the adapter" (a shell entry that calls `require_login(null, false, null, false, true)`), the entry calls it only for a route that `AccessRequirementReader` reports as not public, after routing, never for `help.index`; Moodle's own redirect to its login page is then the login answer on Moodle, an entry of the E2E differences catalogue.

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

- **Password hasher.** `tests/Architecture/PasswordHasherOnlyInStandaloneTest` reads every PHP file under `domain/`, `shells/moodle/` and `shells/wordpress/` and fails when one references `Symfony\Component\PasswordHasher\`, calls `password_hash`, `password_verify`, `password_needs_rehash`, `password_get_info`, `crypt`, `sodium_crypto_pwhash*`, `wp_hash_password`, `wp_check_password`, `wp_set_password`, `hash_internal_user_password`, `validate_internal_user_password` or `update_internal_user_password`, declares a `#[Column]` named `password` or `password_hash`, or holds the string `standalone_users`. A host test seeder may pass a plain test password to the host user API; it never hashes or compares one, and it is not shipped.
- **Standalone-only tokens.** `tests/Architecture/StandaloneOnlyStaysInStandaloneTest` reads every PHP file under `domain/`, `shells/moodle/` and `shells/wordpress/` and fails on any of these, each with a fixture: `Doctrine\`, `PDO`, the classes whose short name is `PdoConnectionAdapter` or starts with `Sqlite`, `Symfony\Component\Console\`, `#[AsCommand]`, `Middag\Framework\Runtime\`, the classes whose short name is `SessionAuthenticator` or `SessionCapabilityChecker`, an implementation of `Symfony\Component\Mailer\Transport\TransportInterface`, `Symfony\Component\Dotenv\`, and the string `standalone_users`.

### Standalone shell

Namespace `Middag\Demo\Helpdesk\Shell\Standalone\`, folder `shells/standalone/src/`. The composition is the one `StandaloneApp::create()` call of FW-025 in `shells/standalone/app.php`; the options are built there from `DemoEnv` and the classes below, and `config/services.php` holds only container definitions, loaded after discovery (FW-025, step 4). The shell has no composition class.

| Class | Kind | Host reason | Calls | Shipped |
|---|---|---|---|---|
| `Middag\Demo\Helpdesk\Shell\Standalone\HelpdeskStandaloneModule` | `AbstractModule` | The standalone composition lists it after `HelpdeskModule`: `build()` adds a `PhpFileLoader` and the domain catalogue files as `Translator` resources; `boot()` resolves the domain's `HelpdeskModelSlotBinder` and calls `bind()`. Only the owner of a composition writes its boot slots (FW-016). | none | yes |
| `Middag\Demo\Helpdesk\Shell\Standalone\Ui\InertiaConfigurationListener` | `#[AsEventListener]` on `kernel.request`, priority 64 | The Inertia configuration is process-wide and the serving product writes it (FW-016); the asset base URL `/build/` and the manifest path under `public/build` exist only in the standalone public directory. It runs before the router, so a 404 or 405 page has it; the 400, 429 and 503 answers that come earlier are rendered without Inertia. | none | yes |
| `Middag\Demo\Helpdesk\Shell\Standalone\Config\DemoEnv` | environment reader | The standalone process reads its configuration from the process environment and `.env` files, which only the app that owns the process has; a host has `ConfigResolverInterface`. | `getenv`, `$_ENV`, `$_SERVER` | yes |
| `Middag\Demo\Helpdesk\Shell\Standalone\Config\DemoComponentContext` | `HostComponentContextInterface` | Names the standalone component, its base path and asset version, which a host states for its own plugin (FW-015). | none | yes |
| `Middag\Demo\Helpdesk\Shell\Standalone\Maintenance\FlagFileMaintenanceGate` | `MaintenanceGateInterface` | The standalone app keeps its maintenance state in a flag file under `var/`, because no host holds it. | none | yes |
| `Middag\Demo\Helpdesk\Shell\Standalone\Http\MaintenanceListener` | `#[AsEventListener]` on `kernel.request`, priority 255 | The composition's own dispatcher is the only place to answer 503 from the maintenance gate before the session and the router (FW-025); it answers before the rate limiter on purpose, so a site in maintenance spends no limiter entry. It reads no request body and changes no state. | none | yes |
| `Middag\Demo\Helpdesk\Shell\Standalone\Hook\DemoHookfileLoader` | `HookfileLoaderInterface` | Hookfiles are a host mechanism (FW-015); the standalone app keeps its hookfiles in `shells/standalone/hooks/`. | `require` | yes |
| `Middag\Demo\Helpdesk\Shell\Standalone\Http\ErrorPageRenderer` | `ExceptionRendererInterface` | The `renderer` option of `create()`: the standalone error page, with no detail in a 500 unless debug is on (FW-025). | none | yes |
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
| `shells/standalone/app.php` | Returns the one `StandaloneApp::create()` call; the only place the options are built. | `require` | yes |
| `shells/standalone/public/index.php` | The web entry: requires `app.php` and calls `run()`. | `require` | yes |
| `shells/standalone/bin/console` | The console entry: requires `app.php` and calls `console()->run()`. | `require`, `exit` | yes |
| `shells/standalone/bin/debug.php` | A local debugging entry: requires `app.php` and calls `handle()` for a request given on the command line. | `require`, `$_SERVER` | no |
| `shells/standalone/config/services.php` | The explicit definitions of the standalone shell: the password hasher, the login rate limiter factory, the mail transport, the component context and the maintenance gate (FW-025, step 4). | none | yes |
| `shells/standalone/hooks/subject-length.php` | A hookfile read by `DemoHookfileLoader`. | none | yes |
| `shells/standalone/coverage/manifest.php`, `coverage/api.php` | The data of the coverage page; each returns an array. | none | yes |
| `shells/standalone/composer.json`, `composer.lock` | The dependencies of the standalone artifact (DEMO-001). | none | yes |

### Moodle and WordPress shells

The Moodle shell uses `local_middaghelpdesk\` in `shells/moodle/classes/` for the classes Moodle requires to be frankenstyle (scheduled and adhoc tasks, the privacy provider) and `Middag\Demo\Helpdesk\Shell\Moodle\` in `shells/moodle/src/` for the others. The WordPress shell uses `Middag\Demo\Helpdesk\Shell\WordPress\` in `shells/wordpress/src/`. Base classes and ports come from `middag-io/moodle` and `middag-io/wordpress`.

Each host shell declares, in its tables in this record and under the rules above: its composition root (the shell owns it, FW-015); its module, whose `boot()` calls the domain's `HelpdeskModelSlotBinder`, and its `InertiaConfigurationListener`; its host callbacks, each of kind "user" or "system"; its component context; its capability map; its schema install and upgrade from the `#[Table]` descriptors; its task or action classes for the queue receiver and each recurring command; its attachment store; the mapping of the translation domain `helpdesk` to its host component; its host files (including `composer.json` and `composer.lock`) with their "Calls". Its test seeders are "Shipped: no".

### Provided by the adapter, never by a shell class

A shell has no row for any of these. The adapter package or the framework implements them, and the conformance kit of FW-024 proves them.

| Concern | Moodle (`middag-io/moodle`) | WordPress (`middag-io/wordpress`) | Standalone (`middag-io/framework`) |
|---|---|---|---|
| `AuthenticatorInterface` | Moodle login. `check()` is true only when Moodle's own `require_login()` would let the user through at system context: not guest, second factor complete, no forced password change, site policy accepted. The adapter proves it in its conformance test; where it does not, the Moodle table lists the one shell entry that calls `require_login(null, false, null, false, true)` before the gate, in that row's "Calls", as the only host check a shell makes. | `wp-login.php` user; `check()` is true for a logged-in user. | `SessionAuthenticator` |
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
| CSRF | `StandaloneApp` binds `SymfonyCsrfTokenVerifier`, and CSRF is on whenever there is a session, with or without a login (FW-021, FW-025). The anonymous login POST and the logout POST need a token. | The sesskey verifier of the adapter. A native form that posts `sesskey` is accepted. | Page routes: the nonce action is the route's token id (`middag` unless `#[Csrf(id:)]` sets another), sent as `_wpnonce` or `_token`. REST routes: `X-WP-Nonce` carries the `wp_rest` nonce that WordPress core checks before the permission callback, and the REST mount gives its routes the token id `wp_rest`, so the verifier checks that action on REST requests only; no domain route names it. No other action validates. |
| Refusal | 403, code `csrf_token_mismatch` | the same | Page routes: the same. REST: a write with an invalid nonce gets WordPress core's 403 `rest_cookie_invalid_nonce`, and a write with no nonce is anonymous to core and gets the gate's login answer; both are entries of the E2E differences catalogue. |
| Access gate | `AccessGate::decide()` through `RouteAccessListener` (FW-020, FW-025). A route without `#[Auth]` requires login (`AccessDefault::RequireLogin`). | `AccessGate::decide()` with the same declarations (FW-020). With `$CFG->forcelogin` on, the public help route requires login; this is an entry of the E2E differences catalogue. | `AccessGate::decide()` in the REST permission callback and for page routes, with the same declarations (FW-020). |
| Capability mapping | The identity: the session holds the domain keys that `login()` stored; `SessionCapabilityChecker` grants a key only for an authenticated user at system scope. | The map onto `local/middaghelpdesk:<name>` (rule 8); a null scope denies. | The map onto `middag_helpdesk_<name>` (rule 8); a scope other than `system`/`0` denies. |
| Scope | No `#[Auth]` under `domain/` sets `context` or `instanceId`, and no definition of `domain/Security/` sets a context level other than system. | the same | the same |
| Capability freshness | The keys are read at login; a change of a user's keys takes effect at the next login. | Moodle evaluates each request. | WordPress evaluates each request. |
| Login | `LoginController`, the form, the hasher and the user repository. | Moodle's own login. | `wp-login.php`. |
| Password hasher | Bound in `config/services.php`, used by `LoginController` and `UserSeeder` only, with `verify($hashedPassword, $plainPassword)`. | No hashing and no verification; a test seeder, not shipped, hands a plain test password to the host user API. | the same |

### Default grants

Each capability is granted by default to these principals and to no other. A host role or a standalone user that is not listed has neither capability. A Moodle site administrator and a WordPress multisite super admin pass every capability check of their host, so they hold both.

| Capability | Standalone | Moodle (`db/access.php`) | WordPress (roles written at activation) |
|---|---|---|---|
| `helpdesk:access` | the seeded `agent` and `supervisor` users | `local/middaghelpdesk:access`: `contextlevel` system, `captype` write, `riskbitmask` `RISK_PERSONAL` and `RISK_SPAM` (it sends mail and webhooks and accepts uploads), archetype `manager` only | `middag_helpdesk_access`: `administrator` and the plugin role `middag_helpdesk_agent` |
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
- **Two shell listeners run before the gate.** FW-016 puts the Inertia configuration in a `kernel.request` listener of the serving product, and FW-025 lets the composition answer maintenance before the session. Both listeners run before `RouteAccessListener`; rule 5 keeps them to writing process configuration and answering 503, with no body read and no stored state.
- **The maintenance answer precedes the rate limiter.** `MaintenanceListener` at 255 runs above the limiter at 252, so a site in maintenance answers every client and counts nobody.
- **Frankenstyle classes in the Moodle shell.** Moodle requires `local_middaghelpdesk\task\...` and `local_middaghelpdesk\privacy\provider` by name, so those classes are outside `Middag\Demo\Helpdesk\Shell\Moodle\`. The test accepts the two namespaces for the Moodle folder and no other.
- **A capability map per host and none for the standalone shell.** The standalone shell stores the domain keys in the session, so its mapping is the identity and needs no class. A host has its own capability names and needs a map.
- **Standalone capabilities are fixed for the session.** `SessionCapabilityChecker` reads the keys that `login()` stored (FW-020), so a revoked key stays until the next login. A host evaluates its capabilities on every request.
- **Queued commands keep their author.** A command dispatched by a gated route runs later with that user's id and no new capability check, as the session rule does; a revocation between dispatch and handling does not stop it.
- **Harness proofs that do not ship.** The fault routes, the debug entry, the seed command and the user seeder are part of the standalone harness and of the E2E runs from the working tree, and are excluded from the artifact.

## Tests that prove it

Tests under `tests/Architecture/` and `tests/Shells/Standalone/` run on plain PHPUnit. Tests under `tests/Shells/Moodle/` run in the Moodle PHPUnit of the E2E image against the installed artifact, except the parser part of `CapabilityMapTest`, which runs on plain PHPUnit; `AccessDeclarationsTest` runs there against the installed artifact with the five assertions of "Access declarations". Tests under `tests/Shells/WordPress/` run under the WordPress test bootstrap against the installed artifact, with the same exception.

| Clause | Test | State |
|---|---|---|
| Every class and class-less PHP file under `shells/` has a row with a valid reason, "Calls" and "Shipped", every row has a class or file, in both directions | `tests/Architecture/ShellClassesDeclaredTest` (`everyShellClassHasARow`, `everyRowHasAClass`, `everyRowHasAReason`, `phpFilesWithoutAClassAreListed`) | planned |
| A class in a namespace of another target, an anonymous class, or a shell without exactly one module and one Inertia listener fails; every callback row has the kind "user" or "system" | `tests/Architecture/ShellClassesDeclaredTest` (`namespaceMatchesTheFolder`, `noAnonymousClass`, `oneModuleAndInertiaListenerPerShell`, `callbackKindIsStated`) | planned |
| Every host callback is a row of the shell's callback table | `tests/Architecture/ShellClassesDeclaredTest` (`hostCallbacksAreListed`) | planned |
| The test fails on its fixtures: an undeclared class, a row without a reason, a foreign namespace, an anonymous class | `tests/Architecture/ShellClassesDeclaredTest` (`fixturesFail`, over `tests/Architecture/Fixtures/Shell/`) | planned |
| No shell file implements, extends, decorates or re-aliases a security port, `AccessGate` or `RouteAccessListener`; no call outside the row's "Calls"; no dynamic call; `login()` and `logout()` only in `LoginController`; no `#[Auth(login: false)]` outside it; no `#[Csrf(disabled: true)]` or `#[Cors]`; no shell listener outside rule 5 | `tests/Architecture/ShellHoldsNoSecurityCodeTest` (`noPortImplementationOrDecoration`, `callsStayInTheRowList`, `noDynamicCall`, `loginOnlyInLoginController`, `noOptOutOutsideLogin`, `shellListenersAreTheListedOnes`, `fixturesFail`) | planned |
| The password hasher, password functions, a password column and the `standalone_users` table appear only in `shells/standalone/` | `tests/Architecture/PasswordHasherOnlyInStandaloneTest` | planned |
| The standalone-only tokens appear only in `shells/standalone/`, each with a fixture | `tests/Architecture/StandaloneOnlyStaysInStandaloneTest` | planned |
| Over the compiled routes of each composition: no `default` source, no `exempt` CSRF, the public routes are exactly the listed ones, every other route is `login+capability`, every key is a definition | `tests/Architecture/DomainAccessDeclarationsTest` (`noDefaultSource`, `noCsrfExempt`, `publicRoutesAreTheListedOnes`, `everyProtectedRouteNamesACapability`, `everyCapabilityKeyIsADefinition`) | planned |
| No domain listener before the gate, no `#[Cors]` in `domain/` and no scope in a domain `#[Auth]` | `tests/Architecture/DomainAccessDeclarationsTest` (`noKernelListenerBeforeTheGate`, `noEventSubscriberInDomain`, `noCorsInDomain`, `noScopeInDomainAuth`) | planned |
| Standalone: the three port ids resolve to the framework classes with no decorator; `RouteAccessListener` is on `kernel.controller` at 128; `AccessGate` and the listener are the framework's classes; the access default is `RequireLogin` | `tests/Shells/Standalone/SecurityBindingsTest` | planned |
| Moodle: the three port ids resolve to the adapter classes with no decorator; `RouteAccessListener` is on `kernel.controller` at 128; `AccessGate` and the listener are the framework's classes; the access default is `RequireLogin` | `tests/Shells/Moodle/SecurityBindingsTest` | planned |
| WordPress: the three port ids resolve to the adapter classes with no decorator; `RouteAccessListener` is on `kernel.controller` at 128; `AccessGate` and the listener are the framework's classes; the access default is `RequireLogin` | `tests/Shells/WordPress/SecurityBindingsTest` | planned |
| Standalone: login required by default; the anonymous login POST and the logout POST need a token; `logout` is POST only; a wrong password is refused; an unknown user answers as a wrong password and still runs one `verify()`; repeated failures are 429; an over-long password or email is 422; `verify()` takes the hash first; a hash that needs it is rehashed; only `name`, `email` and `capabilities` reach `login()` | `tests/Shells/Standalone/StandaloneSecurityDefaultsTest` (`loginRequiredByDefault`, `anonymousPostNeedsToken`, `logoutIsPostOnly`, `passwordVerifyOrder`, `unknownUserAndWrongPasswordAnswerTheSame`, `unknownUserStillRunsOneVerify`, `repeatedFailuresAre429`, `overlongPasswordIs422`, `overlongEmailIs422`, `rehashWhenNeeded`, `loginAttributesHoldNoHash`) | planned |
| Standalone: `helpdesk:supervise` is granted only to a user whose session carries the key; every key `UserSeeder` stores is a definition key; a key change applies at the next login | `tests/Shells/Standalone/StandaloneSecurityDefaultsTest` (`superviseNeedsTheSessionKey`, `seededKeysAreDefinitions`, `capabilityChangeAppliesAtNextLogin`) | planned |
| Standalone: `install:db` creates no login; `seed:demo` refuses when `debug` is false; no seeded password is a constant; no compiled container parameter holds a DSN or a secret | `tests/Shells/Standalone/StandaloneSecurityDefaultsTest` (`installCreatesNoLogin`, `seedRefusesWithoutDebug`, `noPasswordConstant`, `noSecretInContainerParameters`) | planned |
| Moodle: the map is a bijection between the definitions and `db/access.php`, every value starts with `local/middaghelpdesk:`, no value is a core capability, the archetypes and risk bits match "Default grants"; an unmapped key denies and is logged | `tests/Shells/Moodle/CapabilityMapTest` | planned |
| WordPress: the map is a bijection between the definitions and the capabilities written at activation, every value starts with `middag_helpdesk_`, no value is a core capability, the roles match "Default grants"; an unmapped key denies and is logged | `tests/Shells/WordPress/CapabilityMapTest` | planned |
| Moodle: a pending second factor, a forced password change, an unaccepted site policy, a user not fully set up and a user suspended during the session each give "login required"; with the fallback of rule 13, `help.index` stays public | `tests/Shells/Moodle/MoodleLoginStateTest` | planned |
| Moodle: over the routes of the installed artifact, the five assertions of "Access declarations" hold | `tests/Shells/Moodle/AccessDeclarationsTest` | planned |
| WordPress: over the routes of the installed artifact, the REST mount included, the five assertions of "Access declarations" hold | `tests/Shells/WordPress/AccessDeclarationsTest` | planned |
| The same scenarios hold on the three targets: a POST without a token on a page route is 403 `csrf_token_mismatch`, a user without the capability is refused, a host account with no help-desk capability gets 403 on `/tickets`, a guest is not logged in | `e2e/core/csrf-403.spec.ts`, `e2e/core/permission-denied.spec.ts`, `e2e/core/plain-account-denied.spec.ts`, `e2e/core/login-required.spec.ts` | planned |
| On the three targets, the stored path of an uploaded attachment answers 403 or 404 when fetched directly, without the download route | `e2e/core/attachment-direct-url.spec.ts` | planned |

## Consumer impact

- **Demo code.** The shell folders hold exactly the classes and files of the tables of this record. A change that adds a shell class or file adds its row, with its reason, "Calls" and "Shipped", in the same pull request. The standalone shell has no composition class: `app.php` holds the one `StandaloneApp::create()` call.
- **Standalone shell.** Login, the password-bearing user, SQLite, the console, the log cleanup and the capture transport stay in `shells/standalone/`. The domain reaches the user only through the authenticator port and the capability keys the session carries. The installed standalone app has no demo login: `seed:demo` exists only in the working tree.
- **Moodle and WordPress shells.** Each declares its classes, files and callbacks in a table of this record under the rules for every shell. Login, the sesskey or nonce, and capability evaluation are the adapter's; the shell maps capabilities, writes its boot slots and the ui configuration, and projects tasks.
- **middag-io/framework.** Nothing changes in the framework. The record uses FW-013, FW-016, FW-020, FW-021 and FW-025 as written.
- **middag-io/moodle and middag-io/wordpress.** Each adapter provides the ports of "Provided by the adapter" and the capability checker that reads the shell's capability map. Each adapter's dialect accepts the product part of the table prefix from the shell (FW-017). The Moodle authenticator's `check()` follows Moodle's login state at system context; the WordPress REST route registration lets a shell set the token id `wp_rest` on its REST routes.
- **Reviewers.** A pull request that touches `shells/` is reviewed against the tables: a new row needs a host reason that a reader can check and the smallest "Calls" list that works, and a row that names no host fact is rejected.
