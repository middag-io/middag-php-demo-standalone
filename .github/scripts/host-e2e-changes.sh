#!/usr/bin/env bash
# SPDX-License-Identifier: Apache-2.0
# SPDX-FileCopyrightText: 2026 MIDDAG
#
# Usage: host-e2e-changes.sh <moodle|wordpress>
#
# Writes <host>=true to GITHUB_OUTPUT when the E2E job of that host has to
# run: on a push or a manual run always; on a pull request when it changes a
# path the host target is built from or tested by: domain/, the host's shell,
# ui/, e2e/, the build script and what it reads (bin/lib/,
# LICENSES/, NOTICE, LICENSE), the locks, this workflow or this script. The
# Moodle job also installs the fixture plugin of tests/Shells/Moodle/fixtures/,
# and the WordPress jobs also run tests/Shells/WordPress/ (its fixture plugin
# included) behind Apache and nginx with docs/wordpress-nginx.conf.
set -euo pipefail

host="${1:?usage: host-e2e-changes.sh <moodle|wordpress>}"
event="${GITHUB_EVENT_NAME:?}"
output="${GITHUB_OUTPUT:?}"

case "$host" in
  moodle) own='shells/moodle/|tests/Shells/Moodle/fixtures/' ;;
  wordpress) own='shells/wordpress/|tests/Shells/WordPress/' ;;
  *) echo "unknown host $host" >&2; exit 1 ;;
esac

if [ "$event" != "pull_request" ]; then
  echo "${host}=true" >>"$output"
  exit 0
fi

base="${BASE_SHA:?}"
head="${HEAD_SHA:?}"
# Three dots: the changes of the pull request since it left its base, not the
# differences a newer base brings.
changed=$(git diff --name-only "$base...$head")

if printf '%s\n' "$changed" | grep -q -E "^(domain/|${own}|ui/|e2e/|bin/build-target$|bin/lib/|LICENSES/|NOTICE$|LICENSE$|composer\.(json|lock)$|\.github/workflows/ci\.yml$|\.github/scripts/(host-e2e-changes|wordpress-e2e-site|wordpress-web-servers)\.sh$|\.github/scripts/junit-test-ran\.php$|docs/wordpress-nginx\.conf$)"; then
  echo "${host}=true" >>"$output"
else
  echo "${host}=false" >>"$output"
fi
