# middag-helpdesk: the help desk as a WordPress plugin

This folder is the WordPress shell of the help-desk demo: the plugin
`middag-helpdesk`, which runs the host-free help desk of `domain/` inside
WordPress through [`middag-io/wordpress`](https://github.com/middag-io/middag-php-wordpress).
It holds only what WordPress needs from a plugin; the app itself lives in
`domain/` and is the same code the standalone and Moodle shells run
([DEMO-001](../../docs/decisions/DEMO-001-same-app-three-targets.md),
[DEMO-002](../../docs/decisions/DEMO-002-shell-boundary.md)).

| Item | Value |
|------|-------|
| Plugin slug and text domain | `middag-helpdesk` |
| WordPress | 7.0 (PHP 8.3) to 7.1 (PHP 8.4), the range of `middag-io/wordpress` |
| Requires | the Action Scheduler plugin, active before this one is activated |
| Pages | wp-admin, *Help desk*: `wp-admin/admin.php?page=middag-helpdesk&route=%2Ftickets` |
| Public page | `/middag-helpdesk/help` (pretty permalinks) |
| REST | `wp-json/middag-helpdesk/v1/api/...` (the JSON API of the tickets) |
| Tables | `<site prefix>middag_helpdesk_<name>`, for example `wp_middag_helpdesk_tickets` |
| Licence | GPL-2.0-or-later; the built plugin is distributed under the GPL version 3 (see below) |

## What is in this folder

- `middag-helpdesk.php`: the plugin header and the adapter's boot (the kernel
  on `plugins_loaded`, its activation and deactivation).
- `uninstall.php`: the adapter's uninstall, then the plugin's tables, role and
  capabilities, on every site of a network.
- `src/`: the plugin's `Kernel` (over the adapter's `WpKernel`), the shell
  module, the Inertia configuration of the ui build, the admin URL generator,
  the translator decorator, the facade slot, the role installer and the
  uninstall step.
- `dev/seed-users.php`: the E2E test users. It is not shipped.

The plugin has no `domain/`, `languages/` or `ui/` folder in the repository:
`bin/build-target wordpress` writes them into the zip.

## Install the zip

1. Install and activate **Action Scheduler** first, as a plugin of the site
   (`wp plugin install action-scheduler --activate`). The help desk does not
   ship it: its queue runs on Action Scheduler, and its SLA sweep is a cron
   expression that only Action Scheduler can run. Without it, activating the
   help desk stops with a message that names the command that needs it.
2. Build the zip from the repository root: `bin/build-target wordpress`. It
   holds this folder, `domain/` without the seeders, the ui build, the
   language files and a `vendor/` installed without development packages from
   `composer.lock`.
3. Install it as any plugin zip: *Plugins > Add New > Upload Plugin*, or
   `wp plugin install var/build/wordpress/middag-helpdesk.zip --activate`.
   Activation creates the tables, the failure table of the queue, the role and
   the capabilities.
4. Use pretty permalinks (*Settings > Permalinks*) for the public help page.

The compiled container is dumped under the uploads directory
(`middaglib-cache/middag-helpdesk`) and attachments go to the adapter's
protected store (`middaglib-private/`, as `attachments/<token>.bin`), both with deny files for Apache and IIS;
on nginx deny both locations as the adapter's
[API-STABILITY.md](https://github.com/middag-io/middag-php-wordpress/blob/main/API-STABILITY.md#protected-store)
shows: [`docs/wordpress-nginx.conf`](https://github.com/middag-io/middag-php-demo-standalone/blob/main/docs/wordpress-nginx.conf) holds the
two rules for the site's `server` block. CI serves the E2E site behind Apache
and behind nginx with them and checks that the stored path of an upload
answers 403 or 404.

## The queue and the scheduled commands

- **Queue.** The domain's `async` transport is the adapter's Action Scheduler
  transport (`wp-action-scheduler://default`): each message is one action of
  the hook `middag-helpdesk_messenger_envelope` in the group
  `middag-helpdesk`, run by Action Scheduler's own runner (WP-Cron, or
  `wp action-scheduler run --group=middag-helpdesk`). A message that fails for
  good lands in `<site prefix>middag_helpdesk_messenger_failures`;
  `wp middag-helpdesk failed show|retry|remove` works on it.
- **Recurring commands.** The adapter projects each `#[RecurringCommand]` of
  the domain: the SLA sweep (`*/5 * * * *`) as an Action Scheduler recurring
  action (`as_schedule_cron_action()`), the stale-ticket reminder (`1 day`) as
  a WP-Cron event. The plan is written by the hourly reconcile event
  `middag-helpdesk_recurring_reconcile`. To run one now:
  `wp middag-helpdesk recurring run SweepSlaCommand`.

## Capabilities

| Capability | Domain key | Default grant | What it opens |
|------------|------------|---------------|---------------|
| `middag_helpdesk_access` | `helpdesk:access` | `administrator`, `middag_helpdesk_agent` | The admin page: tickets, customers, attachments, the dashboard and the API |
| `middag_helpdesk_supervise` | `helpdesk:supervise` | `administrator` | The agent panel and the parity page |

Activation adds the role `middag_helpdesk_agent` (with `read`) and grants both
capabilities through the adapter's `CapabilityRegistrar`; uninstall revokes
them and removes the role. `Kernel::CAPABILITIES` maps each domain key onto its
capability; a key the map does not know is denied. Every route requires a
WordPress login and one of the two capabilities, except the public help page.
Unsafe requests carry the nonce of the plugin's page action
(`middag-helpdesk:middag`; the ui sends it as `X-CSRF-Token`); a request
without a valid one gets `403` with the code `csrf_token_mismatch`. The REST
routes take WordPress's `wp_rest` nonce. Login, the nonce check and the
capability check are the adapter's; this folder holds none of them.

For a test site, `dev/seed-users.php` (`wp eval-file --use-include`) creates
three users with the password in `DEMO_USER_PASSWORD`: `demo@example.com`
(administrator), `agent@example.com` (`middag_helpdesk_agent`) and
`plain@example.com` (subscriber, no help-desk capability).

## Two copies of the libraries on one site

The plugin ships its own `vendor/` without namespace prefixing (DEMO-001,
"Unprefixed vendor"). Another plugin built on the MIDDAG libraries ships its
own copy of the same classes, and PHP keeps one copy per process: the copy of
the first autoloader that resolves a class wins for the whole request. This is
the adapter's rule ("One copy of the library per PHP process"): every plugin
on the site must accept the version that is loaded, so keep the plugins on one
version of the `middag-io` libraries. Each plugin still boots its own kernel,
container, facade slot and Model slot (WP-011), and the adapter's library
version guard shows administrators a notice when the loaded versions differ.
This folder adds no prefixing of its own.

## Differences from the other targets

The differences catalog (`e2e/targets/differences.ts`) has no entry for
WordPress alone; the entries it shares with another target are listed there.
The admin page URL, once a difference, is closed since `middag-io/wordpress`
2.0.0-rc.12: the page object of an Inertia visit served by the admin entry
names the admin URL, so the browser stays in wp-admin (DEMO-002).

## Licence

The files of this folder are under the GNU General Public License, version 2
or later (`LICENSE`), as the WordPress plugin directory expects. The zip also
carries `domain/` under Apache-2.0, which is compatible with the GPL version 3
and not with the GPL version 2 alone; the plugin as a whole is distributed
under the GNU GPL version 3, whose text is in `LICENSES/GPL-3.0-or-later.txt`
([DEMO-003](../../docs/decisions/DEMO-003-licensing-per-folder.md)).
