#!/usr/bin/env bash
# SPDX-License-Identifier: Apache-2.0
# SPDX-FileCopyrightText: 2026 MIDDAG
#
# Runs the "Quick start" block of README.md as written, then checks that the
# login page and the React bundle answer 200 and that the seeded supervisor
# signs in: with DEMO_USER_PASSWORD when it is set, otherwise with the
# password seed:demo printed, as the README says. `composer serve` runs in the
# background on its fixed port, 8080; `composer test` and `composer check` are
# left to their own CI jobs. A line of the block that this script does not know fails the run, so
# the README cannot gain a step that CI does not run.
set -euo pipefail

readme="${1:-README.md}"
port=8080
seed_log=quickstart-seed.log
jar=quickstart-cookies.txt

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
    "APP_DEBUG=1 composer install:db")
      echo "+ $line"
      bash -c "$line" | tee "$seed_log"
      ;;
    "composer install" | "(cd ui && npm ci && npm run build:host)")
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

# Sign in as the README says: the password of DEMO_USER_PASSWORD, or the one
# seed:demo printed when that variable is not set.
password="${DEMO_USER_PASSWORD:-}"
if [ -z "$password" ]; then
  password=$(sed -n -E 's/^password: ([^ ]+) \(generated.*/\1/p' "$seed_log" | head -n 1)
  if [ -z "$password" ]; then
    echo "::error::DEMO_USER_PASSWORD is not set and seed:demo printed no password"
    exit 1
  fi
  echo "signing in with the password seed:demo printed"
fi

curl -s -o /dev/null -c "$jar" "http://localhost:${port}/login"
xsrf=$(awk '$6 == "XSRF-TOKEN" { print $7 }' "$jar" | python3 -c 'import sys, urllib.parse; print(urllib.parse.unquote(sys.stdin.read().strip()))')
location=$(curl -s -o /dev/null -b "$jar" -c "$jar" -w '%{http_code} %{redirect_url}' \
  -H "X-XSRF-TOKEN: ${xsrf}" \
  --data-urlencode 'email=demo@middag.io' --data-urlencode "password=${password}" \
  "http://localhost:${port}/login")
echo "POST /login -> $location"
case "$location" in
  "303 http://localhost:${port}/") ;;
  *)
    echo "::error::the seeded supervisor did not sign in (expected 303 to /)"
    exit 1
    ;;
esac
