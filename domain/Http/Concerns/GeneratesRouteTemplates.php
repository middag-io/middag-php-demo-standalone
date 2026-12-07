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

namespace Middag\Demo\Helpdesk\Http\Concerns;

/**
 * URL templates the client fills in: a table's `rowHref` or an editable
 * panel's endpoint carry an `{id}` placeholder that the React side replaces
 * with the row value. The router builds the URL, so it carries the host's
 * base path; the `id` is generated as a digit run that satisfies the routes'
 * `\d+` requirement and is then swapped back for the placeholder.
 *
 * For a controller that extends the framework's AbstractController.
 */
trait GeneratesRouteTemplates
{
    /** A digit run no real id of the demo reaches, so it occurs once in the generated URL. */
    private const string ROUTE_TEMPLATE_ID = '9081726354';

    /**
     * The URL of a named route whose `id` parameter is left as the `{id}`
     * placeholder.
     */
    protected function routeTemplate(string $route): string
    {
        return str_replace(self::ROUTE_TEMPLATE_ID, '{id}', $this->generateUrl($route, ['id' => self::ROUTE_TEMPLATE_ID]));
    }
}
