// SPDX-License-Identifier: Apache-2.0
// SPDX-FileCopyrightText: 2026 MIDDAG

/**
 * A Rollup plugin of the host-neutral build (DEMO-003, "npm packages"): it reads
 * the module graph of the bundle as Rollup wrote it, maps every bundled module
 * and asset that comes from node_modules to the package that owns it, and
 * emits two files next to the bundle:
 *
 * - `.vite/third-party.json`: one entry per bundled package (name, version,
 *   declared license, the number of bundled modules), sorted by name; this is
 *   what bin/build-target checks against the license list of each target and
 *   lists in the Moodle thirdpartylibs.xml;
 * - `THIRD-PARTY-LICENSES.txt`: the license text each of those packages ships.
 *
 * The source is the bundle, not the installed tree: a package that is
 * installed but tree-shaken away, or only a dev dependency, is not listed. A
 * bundled file that is itself a pre-built bundle (the ui library ships its
 * dependencies inside its own chunks) names the modules it holds with
 * `//#region node_modules/<package>/...` markers, and each of those packages
 * is listed too, resolved the way Node resolves it from the file. A
 * preserved banner comment ("tailwindcss v4.2.4 | MIT License") names
 * generated code that has no module of its own. A marker whose package cannot be resolved stops
 * the build: a package that cannot be read cannot be checked.
 */
import { existsSync, readdirSync, readFileSync } from "node:fs";
import { dirname, join, resolve, sep } from "node:path";
import type { Plugin } from "vite";

export const THIRD_PARTY_JSON = ".vite/third-party.json";
export const THIRD_PARTY_LICENSES = "THIRD-PARTY-LICENSES.txt";

interface BundledPackage {
  name: string;
  version: string;
  license: string;
  modules: number;
  text: string;
}

const NODE_MODULES = `${sep}node_modules${sep}`;

/** The license text a package root ships, or an empty string. */
function licenseText(root: string): string {
  const file = readdirSync(root).find((name) => /^(licen[cs]e|copying)(\.(md|txt))?$/i.test(name));

  return file ? readFileSync(join(root, file), "utf8").trim() : "";
}

/** The declared license of a package.json: the SPDX string, or the legacy { type } object. */
function declaredLicense(manifest: Record<string, unknown>): string {
  const license = manifest.license;
  if (typeof license === "string") {
    return license;
  }
  if (license && typeof license === "object" && typeof (license as { type?: unknown }).type === "string") {
    return (license as { type: string }).type;
  }

  return "";
}

/** The nearest package root above a file under node_modules: the first package.json that carries a name. */
function packageRoot(file: string): string | null {
  const at = file.lastIndexOf(NODE_MODULES);
  if (at === -1) {
    return null;
  }
  const floor = file.slice(0, at + NODE_MODULES.length - 1);
  let directory = dirname(file);
  while (directory.length > floor.length) {
    const manifest = join(directory, "package.json");
    if (existsSync(manifest) && typeof JSON.parse(readFileSync(manifest, "utf8")).name === "string") {
      return directory;
    }
    directory = dirname(directory);
  }

  return null;
}

/** The package root a module of a pre-built file resolves to: `<dir>/node_modules/<name>` from the file up. */
function resolvePackage(from: string, name: string): string | null {
  let directory = dirname(from);
  for (;;) {
    const candidate = join(directory, "node_modules", name);
    if (existsSync(join(candidate, "package.json"))) {
      return candidate;
    }
    const parent = dirname(directory);
    if (parent === directory) {
      return null;
    }
    directory = parent;
  }
}

const REGION = /^\/\/#region (?:.*\/)?node_modules\/((?:@[^/\s]+\/)?[^/\s]+)\//gm;
const BANNER = /\/\*! ([a-z0-9@/._-]+) v([0-9][^ |]*) \| ([A-Za-z0-9.-]+) License/g;

export function thirdPartyLicenses(): Plugin {
  // Asset names are relative to the project root; module ids are absolute.
  let projectRoot = process.cwd();

  return {
    name: "middag-third-party-licenses",
    apply: "build",
    configResolved(config) {
      projectRoot = config.root;
    },
    generateBundle(_options, bundle) {
      const packages = new Map<string, BundledPackage>();
      const record = (entry: Omit<BundledPackage, "modules">): void => {
        const key = `${entry.name}@${entry.version}`;
        const known = packages.get(key);
        if (known) {
          known.modules += 1;
        } else {
          packages.set(key, { ...entry, modules: 1 });
        }
      };
      const recordRoot = (root: string): void => {
        const manifest = JSON.parse(readFileSync(join(root, "package.json"), "utf8")) as Record<string, unknown>;
        record({ name: String(manifest.name), version: String(manifest.version ?? ""), license: declaredLicense(manifest), text: licenseText(root) });
      };
      const seen = new Set<string>();
      const add = (id: string): void => {
        // Rollup prefixes virtual modules with \0 and may append a query.
        const file = resolve(projectRoot, id.replace(/^\0/, "").split("?")[0]);
        if (seen.has(file)) {
          return;
        }
        seen.add(file);
        const root = packageRoot(file);
        if (root === null) {
          return;
        }
        recordRoot(root);
        if (!/\.(m?js|cjs|css)$/.test(file) || !existsSync(file)) {
          return;
        }
        const source = readFileSync(file, "utf8");
        for (const [, name] of source.matchAll(REGION)) {
          const nested = resolvePackage(file, name);
          if (nested === null) {
            this.error(`${file} bundles ${name}, which is not installed: its license cannot be read.`);
          }
          recordRoot(nested);
        }
        for (const [, name, version, license] of source.matchAll(BANNER)) {
          const installed = resolvePackage(file, name);
          record({ name, version, license, text: installed ? licenseText(installed) : "" });
        }
      };

      for (const output of Object.values(bundle)) {
        if (output.type === "chunk") {
          Object.keys(output.modules).forEach(add);
        } else {
          output.originalFileNames.forEach(add);
        }
      }

      const sorted = [...packages.values()].sort((a, b) => a.name.localeCompare(b.name) || a.version.localeCompare(b.version));
      this.emitFile({
        type: "asset",
        fileName: THIRD_PARTY_JSON,
        source: `${JSON.stringify(sorted.map(({ name, version, license, modules }) => ({ name, version, license, modules })), null, 2)}\n`,
      });
      this.emitFile({
        type: "asset",
        fileName: THIRD_PARTY_LICENSES,
        source: sorted
          .map(({ name, version, license, text }) => `${name} ${version} (${license || "no license declared"})\n\n${text || "No license text shipped with the package."}\n`)
          .join(`\n${"-".repeat(72)}\n\n`),
      });
    },
  };
}
