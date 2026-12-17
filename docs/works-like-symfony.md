# Works like Symfony

`middag-io/framework` is Symfony underneath, and the rule it states is that a Symfony name means Symfony behaviour. The framework's own page, [Works like Symfony](https://github.com/middag-io/middag-php-framework/blob/main/docs/works-like-symfony.md), is the map of that rule and of every deliberate difference.

This page is the other half of the proof. The framework says what should happen; this application is a running program that does it, with no proprietary code. Every Symfony API in the table below is used by this demo, in the file named, and runs on every target: the standalone PSR-15 app and console, the Moodle plugin and the WordPress plugin ([DEMO-001](decisions/DEMO-001-same-app-three-targets.md)).

> The demo is an application, not a package. Nothing here is `@api` and nothing in `domain/` or `shells/` is a contract. Read this page for what it demonstrates, and build on `middag-io/framework` and `middag-io/ui`.

## Why this page exists

A claim that a framework "works like Symfony" is cheap to write and hard to trust. Three things make it checkable here:

1. **The code is open and runnable.** Clone the repository, run it, and read the file named in each row.
2. **The same code runs on three hosts.** `domain/` has no host dependency, so the same `#[Route]`, the same `#[AsMessageHandler]` and the same `#[AsEventListener]` are exercised standalone, inside Moodle and inside WordPress. A behaviour that held only on one target would fail on the others.
3. **The suite proves it.** The demo's tests run the application, not mocks of it, and [`COVERAGE.md`](../COVERAGE.md) maps every `@api` symbol of the installed framework and ui to the test or adapter that exercises it.

## What this application uses, and where

Each row is a Symfony API used as it is in Symfony. The path is a file in this repository that uses it.

| Symfony API | Used in | What it does here |
|---|---|---|
| `#[Route]` (`symfony/routing`) | `domain/Http/TicketController.php` | Declares the help-desk routes, with the same arguments, requirements and defaults Symfony reads. |
| `#[MapRequestPayload]` | `domain/Http/TicketApiController.php` | Hydrates a request body into a DTO and answers 422 with the violations, as Symfony's payload resolver does. |
| `#[MapQueryString]` | `domain/Http/TicketController.php` | Hydrates the query string into a DTO, same resolver, same failure mode. |
| `Request`, `Response`, `JsonResponse`, `RedirectResponse` (`symfony/http-foundation`) | `domain/Http/TicketController.php` | The HTTP objects are Symfony's own; nothing wraps or re-implements them. |
| `#[AsMessageHandler]`, `MessageBusInterface` (`symfony/messenger`) | `domain/Schedule/SweepSlaCommandHandler.php`, `domain/Http/TicketController.php` | Dispatches and handles messages through Symfony Messenger, including the scheduled SLA sweep. |
| `#[AsEventListener]` (`symfony/event-dispatcher`) | `domain/Notification/MailOnTicketCreated.php` | Listens for a domain event with Symfony's attribute and priorities. |
| `#[AsCommand]`, `Command`, `InputInterface`, `OutputInterface` (`symfony/console`) | `shells/standalone/src/Console/MigrateDiscoverCommand.php` | The standalone console is Symfony Console, running on the container's `event_dispatcher`, so `console.*` listeners fire. |
| `#[Autowire]` (`symfony/dependency-injection`) | `domain/Persistence/HelpdeskModelSlotBinder.php` | Injects a parameter or a service by expression, as in Symfony. |
| `#[Exclude]` | across `domain/` | Keeps a class out of discovery, as Symfony's `registerClasses()` honours it. |
| `#[When]` | `domain/Form/TicketForm.php` | Registers a service only in the named environment. |
| `#[Assert\*]` (`symfony/validator`) | `domain/Form/TicketForm.php` | Constraints are Symfony constraints; the violations become the error envelope. |
| `UrlGeneratorInterface` | `domain/Form/TicketForm.php` | Generates URLs server-side through Symfony's generator. |
| `CacheInterface` (`symfony/cache` contracts) | `domain/Form/TicketForm.php` | Caches through the Symfony contract, not a bespoke API. |
| `PasswordHasherInterface` | `shells/standalone/src/Http/LoginController.php` | Hashes and verifies with Symfony's hasher, behind the framework's port. |
| `Mime\Email`, `Mime\Address` (`symfony/mime`) | `domain/Notification/TicketCreatedNotifier.php` | Builds mail with Symfony's own message objects. |

## Where this application is not a Symfony application

These are not differences in Symfony's behaviour. They are consequences of what this demo is, and they are the reason it exists.

- **It has no `config/packages` and no bundles.** Composition is the framework's modules plus `config/services.php` (FW-022). The standalone target wires itself in `shells/standalone`.
- **It is not rendered by Twig.** The web target renders through Inertia and `@middag-io/react`; the Moodle and WordPress targets mount the same components inside the host page.
- **Persistence is not Doctrine ORM.** The `#[Table]`, `#[Column]` and `#[Index]` attributes on the models in `domain/` are `Middag\Framework\Database\Attribute\*`, the framework's own active record and query builder.
- **Access is not SecurityBundle.** `#[Auth]` declares the requirement and the host decides; there is no firewall and no `security.yaml`.
- **The console exists on the standalone target only.** A Moodle or WordPress installation runs the host's CLI, not this one.

Each of these is stated as a deliberate difference, with its reason, in the framework's [Works like Symfony](https://github.com/middag-io/middag-php-framework/blob/main/docs/works-like-symfony.md) and in `API-STABILITY.md` of the framework, which is the normative text.

## Checking a claim

Pick a row, open the file, and read it. Then run the suite:

```sh
composer install
composer test
```

If a Symfony API behaves here in a way Symfony does not, and the framework's page does not list that difference, it is a bug in the framework — report it at
<https://github.com/middag-io/middag-php-framework/issues>.
