# local_middaghelpdesk: the help desk as a Moodle plugin

This folder is the Moodle shell of the help-desk demo: the plugin
`local_middaghelpdesk`, which runs the host-free help desk of `domain/` inside
Moodle through [`middag-io/moodle`](https://github.com/middag-io/middag-php-moodle).
It holds only what Moodle needs from a plugin; the app itself lives in
`domain/` and is the same code the standalone shell runs
([DEMO-001](../../docs/decisions/DEMO-001-same-app-three-targets.md),
[DEMO-002](../../docs/decisions/DEMO-002-shell-boundary.md)).

| Item | Value |
|------|-------|
| Component | `local_middaghelpdesk` |
| Moodle | 4.5 (PHP 8.3) to 5.3 (PHP 8.4) |
| Entry | `/local/middaghelpdesk/index.php`; every route of the domain is a path under it (`/local/middaghelpdesk/index.php/tickets`) |
| Licence | GPL-3.0-or-later (see below) |

## What is in this folder

- `version.php`, `lib.php`, `index.php`: the plugin identity, the two
  callbacks (the navigation node and the library version status check) and
  the one entry script.
- `src/`: the plugin's `Kernel` (over the adapter's base kernel) and its
  composition root `Bootstrap`, the shell module, the translator decorator, the
  facade slot and the privacy repository.
- `classes/`: the classes Moodle loads by component name: the privacy provider
  and the three tasks.
- `db/`: `access.php`, `install.xml` (kept with the XMLDB editor and checked
  against `domain/Schema/` by `tests/Domain/SchemaParityTest`), `tasks.php`,
  `caches.php` and `upgrade.php`.
- `strings/en.php`: the host strings that the build writes into the language
  file, with the catalogue of the domain.
- `cli/seed.php`: the E2E test users. It is not shipped.

The plugin has no `lang/` folder and no `domain/` folder in the repository:
both are written into the zip by `bin/build-target moodle`.

## Install the zip

1. Build the zip from the repository root: `bin/build-target moodle`. It holds
   this folder, `domain/` without the seeders, the ui build, the language files
   and a `vendor/` installed without development packages from
   `composer.lock`.
2. Install it as any plugin zip: unzip it into `local/` of the Moodle code
   (the zip's top folder is `middaghelpdesk`), then run
   `php admin/cli/upgrade.php --non-interactive`, or upload it through
   *Site administration > Plugins > Install plugins*.
3. Grant the capabilities (below) to the roles that work the help desk.

The compiled container is written under `$CFG->localcachedir`, never in the
plugin folder. After a code change without a version change, purge the caches
(`php admin/cli/purge_caches.php`).

## Cron, the queue and the scheduled tasks

The plugin uses Moodle's cron; it needs no worker of its own.

- **Queue.** The domain's `async` transport stores each message as an adhoc
  task of `local_middaghelpdesk\task\messenger_adhoc_task`
  (`moodle-adhoc://async`). Cron runs one message per task with the retry and
  failure rules of the framework; a message that fails for good lands in the
  table `local_middaghelpdesk_failed` (`moodle-failed://default`). To run the
  queue now: `php admin/cli/adhoc_task.php --execute`.
- **Scheduled tasks.** Each recurring command of the domain is one scheduled
  task, `sweep_sla_task` and `remind_stale_tickets_task`; their rows in
  `db/tasks.php` are read from the commands' `#[RecurringCommand]`. To run one
  now: `php admin/cli/scheduled_task.php --execute='\local_middaghelpdesk\task\sweep_sla_task'`.

`tests/Shells/Moodle/ScheduledTaskRowsTest.php` compares `db/tasks.php` with the
domain's recurring commands, and the Moodle E2E target runs both tasks.

## Capabilities

| Capability | Domain key | Default grant | What it opens |
|------------|------------|---------------|---------------|
| `local/middaghelpdesk:access` | `helpdesk:access` | manager | Tickets, customers, attachments, the dashboard and the API |
| `local/middaghelpdesk:supervise` | `helpdesk:supervise` | manager | The agent panel and the parity page |

Both are system-context capabilities. `Kernel::CAPABILITIES` maps each domain
key onto its Moodle capability; a key the map does not know is denied. Every
route requires a Moodle login (the guest is refused) and one of the two
capabilities, except the help page, which is public unless `$CFG->forcelogin`
is on. Unsafe requests carry Moodle's `sesskey`; a request without a valid one
gets `403` with the code `csrf_token_mismatch`. Login, the sesskey check and
the capability check are the adapter's; this folder holds none of them.

For a test site, `cli/seed.php` creates three users with the password in
`DEMO_USER_PASSWORD`: `helpdesksupervisor` (manager at system context),
`helpdeskagent` (a test role with `local/middaghelpdesk:access` only) and
`helpdeskplain` (no help-desk capability).

## Privacy

The plugin implements Moodle's privacy API through the adapter's delegate
(`src/Privacy/HelpdeskPrivacyRepository.php`). The rows it ties to a Moodle
user are the tickets the user opened or was assigned at assignment time, the
comments the user wrote, the user's attachment uploads and the agent linked to
the user. A data request exports them. A deletion request keeps every ticket
and comment in place for the other users' conversation: it removes the user's
authorship and text, marks the comment as deleted, removes the uploads and
their files, and keeps the linked agent with user id 0 and the name
`[deleted]`. The metadata also declares the customers the help desk stores.

## Licence

The files of this folder are under the GNU General Public License, version 3
or later (`LICENSE`), as the Moodle plugins directory requires. The zip also
carries `domain/` under Apache-2.0, which is compatible with the GPL version 3;
the plugin as a whole is distributed under the GNU GPL version 3
([DEMO-003](../../docs/decisions/DEMO-003-licensing-per-folder.md)).
