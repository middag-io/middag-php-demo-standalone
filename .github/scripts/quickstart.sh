#!/usr/bin/env bash
# SPDX-License-Identifier: Apache-2.0
# SPDX-FileCopyrightText: 2026 MIDDAG
#
# Runs the "Quick start" block of README.md as written, then checks that the
# login page and the React bundle answer 200. `composer serve` runs in the
# background; `composer test` and `composer check` are left to their own CI
# jobs. A line of the block that this script does not know fails the run, so
# the README cannot gain a step that CI does not run.
set -euo pipefail

readme="${1:-README.md}"
port="${QUICKSTART_PORT:-8080}"

mapfile -t lines < <(awk '/^## Quick start/{f=1} f && /^```bash/{b=1; next} b && /^```/{exit} b' "$readme" | sed -E 's/[[:space:]]+#.*$//' | sed '/^[[:space:]]*$/d')
if [ "${#lines[@]}" -eq 0 ]; then
  echo "::error::no bash block under '## Quick start' in $readme"
  exit 1
fi

server_pid=""
cleanup() {
  # The server runs in its own process group (set -m below): stopping the
  # group stops composer and the php -S it started.
  if [ -n "$server_pid" ]; then
    kill -- "-$server_pid" 2>/dev/null || true
  fi
}
trap cleanup EXIT

for line in "${lines[@]}"; do
  case "$line" in
    "composer serve")
      echo "+ $line (background)"
      set -m
      composer serve >quickstart-serve.log 2>&1 &
      server_pid=$!
      set +m
      ;;
    "composer test" | "composer check")
      echo "skip: $line (its own CI job)"
      ;;
    "composer install" | "APP_DEBUG=1 composer install:db" | "(cd ui && npm ci && npm run build:host)")
      echo "+ $line"
      bash -c "$line"
      ;;
    *)
      echo "::error::unknown quick start step: $line"
      exit 1
      ;;
  esac
done

if [ -z "$server_pid" ]; then
  echo "::error::the quick start block has no 'composer serve'"
  exit 1
fi

for _ in $(seq 1 30); do
  curl -sf -o /dev/null "http://localhost:${port}/login" && break
  sleep 1
done

status() { curl -s -o /dev/null -w '%{http_code}' "http://localhost:${port}$1"; }
login=$(status /login)
bundle=$(status /build/app.js)
echo "/login -> $login, /build/app.js -> $bundle"
test "$login" = "200"
test "$bundle" = "200"
