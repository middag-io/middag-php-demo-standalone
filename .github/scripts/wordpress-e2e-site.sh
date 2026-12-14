#!/usr/bin/env bash
# SPDX-License-Identifier: Apache-2.0
# SPDX-FileCopyrightText: 2026 MIDDAG
#
# Usage: wordpress-e2e-site.sh <major> [--no-action-scheduler]
#
# Builds the WordPress site the E2E suite runs against, from a checkout of
# the demo (the current directory) with the ui bundle already built
# (npm run build:dist):
#
#   1. WordPress: the newest release of the major (for example 7.1 gives
#      7.1.5) from the api.wordpress.org stable-check list, downloaded by
#      WP-CLI into WORDPRESS_DIR, installed on the database of WORDPRESS_DB_*
#      at WORDPRESS_URL, with pretty permalinks (the front route needs them);
#   2. Action Scheduler as a plugin of the site, the version and SHA-256
#      pinned below, activated, its migration finished so the queue is the
#      database store;
#   3. the plugin zip of bin/build-target wordpress, installed and activated,
#      and beside it the fixture plugin of tests/Shells/WordPress/fixtures,
#      a second framework-based plugin on the help desk's libraries;
#   4. the E2E users (shells/wordpress/dev/seed-users.php, DEMO_USER_PASSWORD)
#      and the sample data (e2e/targets/wordpress/seed-domain.php);
#   5. the recurring plan written now (the adapter's reconcile, WP-010) and
#      reported: the Action Scheduler action of the cron command and the
#      WP-Cron event of the frequency command.
#
# With --no-action-scheduler it stops after step 3 and proves the activation
# failure instead: `wp plugin activate` fails, the plugin stays inactive, the
# log names the command that needs Action Scheduler, and the site holds no
# table and no WP-Cron event of the plugin.
#
# Environment: WORDPRESS_DIR, WORDPRESS_URL, WORDPRESS_DB_HOST,
# WORDPRESS_DB_NAME, WORDPRESS_DB_USER, WORDPRESS_DB_PASSWORD,
# DEMO_USER_PASSWORD; WP_CLI (default: the `wp` on the PATH) and PHP_BINARY (default `php`).
set -euo pipefail

readonly ACTION_SCHEDULER_VERSION='3.9.3'
readonly ACTION_SCHEDULER_SHA256='c4a441be948a1730ddc564607442e25e99c03e0f8ab2ee7719420545522112eb'

major="${1:?usage: wordpress-e2e-site.sh <major> [--no-action-scheduler]}"
with_action_scheduler=1
[ "${2:-}" = "--no-action-scheduler" ] && with_action_scheduler=0

dir="${WORDPRESS_DIR:?}"
url="${WORDPRESS_URL:?}"
php="${PHP_BINARY:-php}"
# The default goes through `command`: a bare `wp` here would name the wp()
# function below, which would call itself until the shell runs out of memory.
read -r -a wp_cli <<<"${WP_CLI:-command wp}"

wp() {
  "${wp_cli[@]}" --path="$dir" "$@"
}

die() {
  echo "wordpress-e2e-site: $*" >&2
  exit 1
}

# 1. WordPress.
version="$(curl -fsSL https://api.wordpress.org/core/stable-check/1.0/ | "$php" -r '
  $major = $argv[1];
  $releases = array_map("strval", array_keys(json_decode((string) stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR)));
  $matches = array_values(array_filter($releases, static fn (string $v): bool => preg_match("/^" . preg_quote($major, "/") . "(\\.\\d+)?$/", $v) === 1));
  usort($matches, "version_compare");
  echo end($matches) ?: "";
' "$major")"
[ -n "$version" ] || die "no WordPress release of $major"
echo "WordPress $version"

rm -rf "$dir"
mkdir -p "$dir"
wp core download --version="$version" --skip-content
mkdir -p "$dir/wp-content/plugins" "$dir/wp-content/uploads" "$dir/wp-content/mu-plugins"
# Mail is off, as on the Moodle site ($CFG->noemailever): a runner has no
# sendmail, and the queue drain mails the help desk's mailbox for each new
# ticket. wp_mail() reports a sent message and sends nothing.
cat >"$dir/wp-content/mu-plugins/e2e-no-mail.php" <<'PHP'
<?php
add_filter('pre_wp_mail', static fn (): bool => true);
PHP
# The suite runs the queue itself (wp action-scheduler run), as it runs the
# schedule with WP-Cron off. Action Scheduler's async request runner would
# drain the queue from any wp-admin request (a loopback POST to
# admin-ajax.php, at most once a minute), so a spec that asserts a message is
# still queued before its trigger (core 6) would race it.
cat >"$dir/wp-content/mu-plugins/e2e-no-async-runner.php" <<'PHP'
<?php
add_filter('action_scheduler_allow_async_request_runner', '__return_false');
PHP
wp config create --dbname="${WORDPRESS_DB_NAME:?}" --dbuser="${WORDPRESS_DB_USER:?}" \
  --dbpass="${WORDPRESS_DB_PASSWORD:?}" --dbhost="${WORDPRESS_DB_HOST:?}" --skip-check --extra-php <<'PHP'
define('WP_DEBUG', true);
define('WP_DEBUG_LOG', true);
define('WP_DEBUG_DISPLAY', false);
// The suite runs the queue and the schedule itself (WP-CLI).
define('DISABLE_WP_CRON', true);
PHP
wp core install --url="$url" --title=E2E --admin_user=admin --admin_password="admin-$(openssl rand -hex 12)" \
  --admin_email=admin@example.com --skip-email
wp rewrite structure '/%postname%/'

# 2. Action Scheduler, as a plugin of the site.
if [ "$with_action_scheduler" = 1 ]; then
  work="$(mktemp -d)"
  curl -fsSL -o "$work/action-scheduler.zip" "https://downloads.wordpress.org/plugin/action-scheduler.${ACTION_SCHEDULER_VERSION}.zip"
  actual="$("$php" -r 'echo hash_file("sha256", $argv[1]);' "$work/action-scheduler.zip")"
  [ "$actual" = "$ACTION_SCHEDULER_SHA256" ] || die "SHA-256 mismatch for action-scheduler $ACTION_SCHEDULER_VERSION"
  unzip -q "$work/action-scheduler.zip" -d "$dir/wp-content/plugins"
  rm -rf "$work"
  wp plugin activate action-scheduler
  # A fresh site runs Action Scheduler on its hybrid store until the
  # migration is done; finish it, so the queue is the database store.
  wp action-scheduler migrate
fi

# 3. The plugin.
"$php" bin/build-target wordpress >/dev/null
wp plugin install var/build/wordpress/middag-helpdesk.zip

if [ "$with_action_scheduler" = 0 ]; then
  if wp plugin activate middag-helpdesk; then
    die "the plugin was activated without Action Scheduler"
  fi

  if wp plugin is-active middag-helpdesk; then
    die "the plugin is active without Action Scheduler"
  fi

  # The fatal error of the activation is logged (WP_DEBUG_LOG), not displayed.
  grep -o 'Middag\\Demo\\Helpdesk\\Schedule\\SweepSlaCommand needs Action Scheduler[^.]*' "$dir/wp-content/debug.log" | head -1 \
    || die "the activation failure does not name SweepSlaCommand"
  # The failure comes before the activation creates anything: no table of the
  # plugin and no session sweep.
  tables="$(wp db query "SHOW TABLES LIKE '%middag_helpdesk_%'" --skip-column-names)"
  [ -z "$tables" ] || die "a failed activation left tables behind: $tables"

  if wp cron event list --fields=hook --format=csv | grep -q 'middag-helpdesk'; then
    die "a failed activation left a WP-Cron event of the plugin behind"
  fi

  echo "The activation without Action Scheduler failed before creating anything and named the command."
  exit 0
fi

wp plugin activate middag-helpdesk

# The second framework-based plugin of the site, on the help desk's
# libraries: tests/Shells/WordPress/TwoPluginsOneSiteTest reads both.
rm -rf "$dir/wp-content/plugins/helpdesk-fixture"
cp -R tests/Shells/WordPress/fixtures/helpdesk-fixture "$dir/wp-content/plugins/helpdesk-fixture"
wp plugin activate helpdesk-fixture

# 4. Users and sample data.
DEMO_USER_PASSWORD="${DEMO_USER_PASSWORD:?}" wp eval-file --use-include shells/wordpress/dev/seed-users.php
wp eval-file --use-include e2e/targets/wordpress/seed-domain.php

# 5. The recurring plan, written now and reported.
wp cron event run middag-helpdesk_recurring_reconcile
report="$(wp eval-file --use-include e2e/targets/wordpress/recurring-hooks.php | tail -n 1)"
echo "$report"
sweep="$("$php" -r 'echo json_decode($argv[1], true, 512, JSON_THROW_ON_ERROR)["SweepSlaCommand"]["hook"];' "$report")"
echo "--- wp action-scheduler action list --hook=$sweep"
wp action-scheduler action list --hook="$sweep" --fields=id,hook,status,recurring,scheduled_date
echo "--- wp cron event list"
wp cron event list --fields=hook,next_run_relative,recurrence
