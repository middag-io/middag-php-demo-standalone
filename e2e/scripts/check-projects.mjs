#!/usr/bin/env node
// SPDX-License-Identifier: Apache-2.0
// SPDX-FileCopyrightText: 2026 MIDDAG

/**
 * Fails when a project of playwright.config.ts is missing from the CI E2E job:
 * every project name must appear as --project=<name> in .github/workflows/ci.yml
 * (the core project counts when the job runs `playwright test core/`). The
 * check reads the gating job only, the part of ci.yml before the e2e-highest
 * job, which runs the desktop projects by design.
 * CI runs it before the suite: node e2e/scripts/check-projects.mjs
 */
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';

const CONFIG = fileURLToPath(new URL('../playwright.config.ts', import.meta.url));
const CI = fileURLToPath(new URL('../../.github/workflows/ci.yml', import.meta.url));

const config = readFileSync(CONFIG, 'utf8');
const projectsBlock = config.slice(config.indexOf('projects: ['));
const projects = [...projectsBlock.matchAll(/\bname:\s*'([^']+)'/g)].map((m) => m[1]);
if (projects.length === 0) {
  console.error('check-projects: no project found in playwright.config.ts');
  process.exit(1);
}

const workflow = readFileSync(CI, 'utf8');
const end = workflow.search(/^ {2}e2e-highest:/m);
const gating = end === -1 ? workflow : workflow.slice(0, end);
const listed = new Set([...gating.matchAll(/--project=([\w-]+)/g)].map((m) => m[1]));
if (/playwright test core\//.test(gating)) {
  listed.add('core');
}

const missing = projects.filter((name) => !listed.has(name));
if (missing.length > 0) {
  console.error(`check-projects: playwright.config.ts projects missing from the CI E2E job: ${missing.join(', ')}`);
  process.exit(1);
}

console.log(`check-projects: ${projects.length} projects, all run in CI`);
