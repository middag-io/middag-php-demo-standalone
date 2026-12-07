<?php

// SPDX-License-Identifier: Apache-2.0
// SPDX-FileCopyrightText: 2026 MIDDAG

declare(strict_types=1);

/**
 * middag-io/demo-standalone — standalone proof harness for the MIDDAG OSS stack.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Demo\Helpdesk\Shell\Standalone\Http;

use Middag\Demo\Helpdesk\Shell\Standalone\Config\DemoComponentContext;
use Middag\Framework\Http\Inertia\InertiaConfiguration;
use Symfony\Component\DependencyInjection\Attribute\Exclude;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The Inertia option of the standalone composition: the asset version and
 * the HTML document a first (non-Inertia) visit receives.
 */
#[Exclude]
final class InertiaHtmlPage
{
    public const string APP_ID = 'middag-app';

    private function __construct() {}

    public static function configuration(): InertiaConfiguration
    {
        return new InertiaConfiguration(
            version: (new DemoComponentContext())->assetVersion(),
            htmlBootstrap: self::render(...),
            appId: self::APP_ID,
        );
    }

    /**
     * The document of a first visit. The asset URLs sit under the request's base
     * path, so the app served from a sub-path (`/app/index.php` or a rewritten
     * `/app`) loads `/app/build/...`; at the root they stay `/build/...`.
     *
     * @param array<string, mixed> $page
     */
    public static function render(array $page, string $json, string $attribute, Request $request): Response
    {
        $build = htmlspecialchars($request->getBasePath() . '/build/', ENT_QUOTES);

        return new Response(
            '<!doctype html>'
            . '<html lang="en"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<title>middag help desk</title>'
            . '<link rel="stylesheet" href="' . $build . 'style.css">'
            . '</head><body>'
            // Inertia v3 reads the initial page from a JSON <script data-page>;
            // escape `</` so a string value cannot close the tag early.
            . '<script data-page="' . self::APP_ID . '" type="application/json">' . str_replace('</', '<\/', $json) . '</script>'
            . '<div id="' . self::APP_ID . '" data-middag-helpdesk-app></div>'
            . '<div id="middag-portals" class="middag-root"></div>'
            . '<script type="module" src="' . $build . 'app.js"></script>'
            . '</body></html>',
            200,
            ['Content-Type' => 'text/html; charset=utf-8'],
        );
    }
}
