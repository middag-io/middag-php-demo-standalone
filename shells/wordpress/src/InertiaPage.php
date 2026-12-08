<?php

// SPDX-License-Identifier: GPL-2.0-or-later
// SPDX-FileCopyrightText: 2026 MIDDAG

declare(strict_types=1);

/**
 * middag-io/demo-helpdesk-wordpress — the MIDDAG help desk as a WordPress plugin.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     GPL-2.0-or-later
 */

namespace Middag\Demo\Helpdesk\Shell\WordPress;

use Middag\Framework\Http\Inertia\InertiaConfiguration;
use Middag\WordPress\Http\WpRequestFactory;
use Middag\WordPress\Http\WpSurface;
use Symfony\Component\DependencyInjection\Attribute\Exclude;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The plugin's Inertia configuration (DEMO-001, "One ui build"), the
 * definition Kernel::services() hands to the adapter (WP-011, "Inertia has one
 * writer"): the Vite manifest as the bundle path, the plugin's URL generator,
 * the mount id the adapter derives from the component and a first visit that
 * mounts the host-neutral bundle. In wp-admin the admin entry puts the body
 * inside the admin shell; on the front route it is the whole document. Asset
 * URLs are built when the page renders, so the dump holds no site URL.
 */
#[Exclude]
final class InertiaPage
{
    private function __construct() {}

    public static function configuration(UrlGeneratorInterface $urls): InertiaConfiguration
    {
        return new InertiaConfiguration(
            bundlePath: self::manifestPath(),
            urlGenerator: static fn (string $route, array $parameters): string => $urls->generate($route, $parameters),
            htmlBootstrap: self::firstVisit(...),
            appId: Kernel::APP_ID,
        );
    }

    /**
     * The first visit: the page as JSON, the mount element and the entry
     * script of the manifest. In wp-admin the stylesheets are enqueued in the
     * admin head by {@see self::enqueueStyles()}; the front route prints its
     * own document, with the stylesheets in its head.
     *
     * @param array<string, mixed> $page
     */
    public static function firstVisit(array $page, string $json, string $attribute = '', ?Request $request = null): Response
    {
        $id = htmlspecialchars(Kernel::APP_ID, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        [$script, $styles] = self::entryAssets();

        // The ui reads the initial page from a JSON <script data-page>;
        // escape `</` so a string value cannot close the tag early.
        $body = '<script type="application/json" data-page="' . $id . '">' . str_replace('</', '<\/', $json) . '</script>'
            . '<div id="' . $id . '" data-middag-helpdesk-app class="middag-root"></div>'
            . ($script === null ? '' : '<script type="module" src="' . htmlspecialchars($script, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"></script>');

        if ($request instanceof Request && $request->attributes->get(WpRequestFactory::SURFACE_ATTRIBUTE) === WpSurface::Front->value) {
            $title = htmlspecialchars((string) get_bloginfo('name'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $links = '';

            foreach ($styles as $style) {
                $links .= '<link rel="stylesheet" href="' . htmlspecialchars($style, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '">';
            }

            $body = '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>'
                . $title . '</title>' . $links . '</head><body>' . $body . '</body></html>';
        }

        return new Response($body);
    }

    /**
     * Enqueue the manifest's stylesheets on the plugin's admin screens, from
     * `admin_enqueue_scripts`: WordPress prints them in the admin head after
     * the core admin CSS, so a host class rule loses to the ui inside
     * `.middag-root`.
     */
    public static function enqueueStyles(): void
    {
        foreach (self::entryAssets()[1] as $index => $style) {
            wp_enqueue_style(Kernel::COMPONENT . '-ui-' . $index, $style, [], null);
        }
    }

    private static function manifestPath(): string
    {
        return __DIR__ . '/../' . Kernel::UI_DIRECTORY . '/.vite/manifest.json';
    }

    /**
     * The entry script and its stylesheets from the Vite manifest, as URLs
     * under the plugin directory.
     *
     * @return array{0: null|string, 1: list<string>}
     */
    private static function entryAssets(): array
    {
        $manifest = is_file(self::manifestPath()) ? json_decode((string) file_get_contents(self::manifestPath()), true) : null;

        foreach (\is_array($manifest) ? $manifest : [] as $chunk) {
            if (!\is_array($chunk) || ($chunk['isEntry'] ?? false) !== true || !\is_string($chunk['file'] ?? null)) {
                continue;
            }

            $styles = array_values(array_filter((array) ($chunk['css'] ?? []), \is_string(...)));

            return [self::assetUrl($chunk['file']), array_map(self::assetUrl(...), $styles)];
        }

        return [null, []];
    }

    private static function assetUrl(string $file): string
    {
        return plugins_url(Kernel::UI_DIRECTORY . '/' . ltrim($file, '/'), Kernel::pluginFile());
    }
}
