// SPDX-License-Identifier: Apache-2.0
// SPDX-FileCopyrightText: 2026 MIDDAG

import { http, router } from "@inertiajs/react";

/** The header every host's CSRF verifier reads (the framework's own). */
export const CSRF_HEADER = "X-CSRF-Token";

/**
 * Send the page's CSRF token on every Inertia request.
 *
 * Each host shares its token as the framework's `csrfToken` page prop: the
 * standalone token, Moodle's sesskey, the WordPress nonce of the plugin's page
 * action. A host that also sets the readable `XSRF-TOKEN` cookie gets the same
 * value from the cookie; WordPress sets no such cookie, so the prop is the
 * only carrier there. The token is read from the first page (the JSON
 * `<script data-page>` of the mount) and refreshed on every navigation, and it
 * is sent only to the page's own origin.
 */
export function installCsrfHeader(mount: HTMLElement): void {
  let token = tokenOf(readPage(mount));

  router.on("navigate", (event) => {
    token = tokenOf(event.detail.page);
  });

  http.onRequest((config) => {
    // The token goes to this page's origin only, never to another site.
    if (token === "" || !isSameOrigin(config.url)) {
      return config;
    }

    return { ...config, headers: { ...config.headers, [CSRF_HEADER]: token } };
  });
}

/** Whether a request URL, absolute or relative, points at the origin of this page. */
export function isSameOrigin(url: string): boolean {
  try {
    return new URL(url, window.location.href).origin === window.location.origin;
  } catch {
    return false;
  }
}

function readPage(mount: HTMLElement): unknown {
  const raw = document.querySelector<HTMLScriptElement>(
    `script[data-page="${CSS.escape(mount.id)}"]`,
  )?.textContent;
  if (!raw) {
    return null;
  }

  try {
    return JSON.parse(raw);
  } catch {
    return null;
  }
}

/** The `csrfToken` prop of a page object, or '' when it has none. */
export function tokenOf(page: unknown): string {
  if (typeof page !== "object" || page === null) {
    return "";
  }

  const token = (page as { props?: Record<string, unknown> }).props?.csrfToken;

  return typeof token === "string" ? token : "";
}
