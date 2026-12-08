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

namespace Middag\Demo\Helpdesk\Shell\WordPress\Routing;

use Middag\Demo\Helpdesk\Shell\WordPress\Kernel;
use Middag\WordPress\Http\Routing\PublicRouteRegistrar;
use Middag\WordPress\Http\Routing\WpRouter;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;

/**
 * The URLs of the help desk on WordPress. The adapter's router generates
 * Symfony paths (`/tickets/7`) and leaves the wp-admin URL to the plugin: the
 * admin entry reads the path from the `route` argument of the plugin's page
 * (`admin.php?page=middag-helpdesk&route=/tickets/7`, WpRouter). This
 * generator writes that URL for an admin route, the site URL for the front
 * route, and WordPress's own logout URL for `logout`, the one route of the
 * domain's shared props that the host owns.
 */
final readonly class AdminUrlGenerator implements UrlGeneratorInterface
{
    /** The route of the shared props that names the host's logout. */
    public const string LOGOUT = 'logout';

    public function __construct(
        private WpRouter $router,
    ) {}

    public function generate(string $name, array $parameters = [], int $referenceType = self::ABSOLUTE_PATH): string
    {
        if ($name === self::LOGOUT) {
            // wp_logout_url() escapes its query for HTML (`&amp;`); the ui
            // takes the URL itself, so the escape is undone.
            return html_entity_decode(wp_logout_url(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        $path = $this->router->generate($name, $parameters);
        $route = $this->router->getRoutes()->get($name);

        if ($route instanceof Route && $route->getOption(PublicRouteRegistrar::FRONT_OPTION) === true) {
            return home_url($path);
        }

        [$route, $query] = array_pad(explode('?', $path, 2), 2, '');

        // The path stays readable in the route argument: `/` needs no escape
        // in a query, and every other reserved character is escaped.
        return admin_url('admin.php?page=' . Kernel::COMPONENT . '&route=' . str_replace('%2F', '/', rawurlencode($route)) . ($query === '' ? '' : '&' . $query));
    }

    public function setContext(RequestContext $context): void
    {
        $this->router->setContext($context);
    }

    public function getContext(): RequestContext
    {
        return $this->router->getContext();
    }
}
