#!/usr/bin/env bash
# SPDX-License-Identifier: Apache-2.0
# SPDX-FileCopyrightText: 2026 MIDDAG
#
# Writes moodle=true to GITHUB_OUTPUT when the Moodle E2E job has to run: on
# a push or a manual run always; on a pull request when it changes a path the
# Moodle target is built from or tested by.
set -euo pipefail

event="${GITHUB_EVENT_NAME:?}"
output="${GITHUB_OUTPUT:?}"

if [ "$event" != "pull_request" ]; then
  echo "moodle=true" >>"$output"
  exit 0
fi

base="${BASE_SHA:?}"
head="${HEAD_SHA:?}"
changed=$(git diff --name-only "$base" "$head")

if printf '%s\n' "$changed" | grep -q -E '^(domain/|shells/moodle/|ui/|e2e/|bin/build-target$|composer\.(json|lock)$|\.github/workflows/ci\.yml$|\.github/scripts/moodle-e2e)'; then
  echo "moodle=true" >>"$output"
else
  echo "moodle=false" >>"$output"
fi
