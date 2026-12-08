// SPDX-License-Identifier: Apache-2.0
// SPDX-FileCopyrightText: 2026 MIDDAG

/**
 * Production entry point for custom host.
 *
 * Uses real createInertiaApp — the host platform (your backend)
 * serves the HTML and Inertia page props. This file is the build target
 * for `npm run build:host`.
 *
 * NOT used by `npm run dev` — that uses src/main.tsx with mock adapters.
 *
 * The bundle holds no element id (DEMO-001, "One ui build"): it mounts on the
 * first element that carries `data-middag-helpdesk-app`, under the id the
 * server gave that element.
 */
import { createRoot } from "react-dom/client";
import { createInertiaApp } from "@inertiajs/react";
import { FlashProvider, I18nProvider, ProgressProvider } from "@middag-io/react";
import "@middag-io/react/style.css";
import "./theme.css";
import { registerDefaults } from "./app/register";
import { resolvePageComponent } from "./app/page-resolver";
import { installCsrfHeader } from "./app/csrf";

registerDefaults();

const mount = document.querySelector<HTMLElement>("[data-middag-helpdesk-app]");
if (!mount?.id) {
  throw new Error("The page has no element with data-middag-helpdesk-app and an id to mount the help desk on.");
}

installCsrfHeader(mount);

createInertiaApp({
  id: mount.id,
  resolve: (name) => resolvePageComponent(name),
  setup({ el, App, props }) {
    el.classList.add("middag-root");

    createRoot(el).render(
      <ProgressProvider>
        <App {...props}>
          {({ Component, props: pageProps, key }) => (
            <I18nProvider>
              {/* The server flash (a list per level) as toasts, on every visit. */}
              <FlashProvider>
                <Component key={key} {...pageProps} />
              </FlashProvider>
            </I18nProvider>
          )}
        </App>
      </ProgressProvider>,
    );
  },
});
