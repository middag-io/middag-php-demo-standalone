// SPDX-License-Identifier: Apache-2.0
// SPDX-FileCopyrightText: 2026 MIDDAG

/**
 * The host-neutral build of DEMO-001 ("One ui build"), for the plugin targets.
 *
 * Usage: npm run build:dist   → ui/dist/, which bin/build-target copies into
 * each plugin artifact.
 *
 * Builds src/entry-custom.tsx with `base: './'` and a Vite manifest
 * (`.vite/manifest.json`), so every chunk and asset is imported relative to the
 * file that imports it and the shell finds the entry through the manifest. The
 * CSS is code split, so the manifest lists the stylesheet of the entry under its
 * `css` key, where a host shell reads the links it renders. The bundle holds no
 * absolute URL, no host path and no element id. The third-party plugin writes
 * `.vite/third-party.json` and `THIRD-PARTY-LICENSES.txt` from the module graph
 * of the bundle (vite.third-party.ts), which bin/build-target checks.
 *
 * `define.amd` is hidden: a Moodle page loads RequireJS, and the UMD wrappers in
 * the bundle (nprogress, decimal.js, classnames) would otherwise register
 * anonymous AMD modules ("Mismatched anonymous define()").
 */
import { defineConfig } from "vite";
import react from "@vitejs/plugin-react";

import { resolve } from "path";
import { thirdPartyLicenses } from "./vite.third-party";

export default defineConfig({
  plugins: [react(), thirdPartyLicenses()],
  define: { "process.env.NODE_ENV": JSON.stringify("production"), "define.amd": "undefined" },
  resolve: { alias: { "@/": resolve(__dirname, "src") + "/" } },
  base: "./",
  build: {
    outDir: resolve(__dirname, "dist"),
    emptyOutDir: true,
    manifest: true,
    rollupOptions: {
      input: resolve(__dirname, "src/entry-custom.tsx"),
    },
  },
});
