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

namespace Middag\Demo\Helpdesk\Page;

use Closure;
use InvalidArgumentException;
use Middag\Ui\Navigation\Contract\NavigationRegistryInterface;
use Middag\Ui\Navigation\NavigationNode;
use Middag\Ui\Navigation\NavigationTree;
use Middag\Ui\Shared\Enum\Emphasis;
use Middag\Ui\Shared\Enum\Tone;
use Middag\Ui\Shared\ValueObject\Translatable;
use Symfony\Component\DependencyInjection\Attribute\Exclude;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The demo's navigation registry. middag-io/ui ships the contract and the node
 * value object; no OSS library ships an implementation (a host adapter brings
 * its own), so the demo implements it: groups and sections hold items, items
 * point at named routes resolved by the given closure or at an external
 * http(s) URL used as given, and build() returns the NavigationTree the shell
 * reads. Labels are stored as given: a Translatable reaches the client as
 * {key, domain, params?} and is never resolved here.
 */
#[Exclude]
final class HelpdeskNavigationRegistry implements NavigationRegistryInterface
{
    /** Lowercase http(s) prefix, a non-empty host, and no whitespace or control characters anywhere. */
    private const string EXTERNAL_HREF = '#^https?://[^/\s\x00-\x1F\x7F]+[^\s\x00-\x1F\x7F]*$#D';

    /** @var array<string, array{key: string, label: string|Translatable, icon: ?string, route: ?string, params: array<string, mixed>, href: ?string, weight: int, parent: ?string, entityType: ?string, badgeEmphasis: ?Emphasis, tone: ?Tone, target: ?string}> */
    private array $nodes = [];

    /** @var array<string, string> */
    private array $capabilities = [];

    /** @var array<string, bool> */
    private array $collapsible = [];

    /** @var array<string, true> */
    private array $drilldown = [];

    /** @var array<string, Closure> */
    private array $badges = [];

    /** @var null|list<string> the held capabilities, once resolved */
    private ?array $held = null;

    /**
     * @param Closure(string, array<string, mixed>): string $url              route name + params => URL
     * @param Closure(): list<string>|list<string>          $heldCapabilities the keys the user holds, or a closure that answers them when a node with a capability is first checked
     */
    public function __construct(
        private readonly Closure $url,
        private readonly array|Closure $heldCapabilities = [],
    ) {}

    /**
     * The NavigationTree of the app shell. The active node follows the first
     * path segment of the request.
     *
     * @param list<string>      $capabilities held by the session user
     * @param null|list<string> $routes       the route names the host serves, or null for all
     */
    public static function tree(UrlGeneratorInterface $urls, array $capabilities, string $path, ?array $routes = null): NavigationTree
    {
        $activeRoute = match (explode('/', trim($path, '/'))[0]) {
            'tickets' => 'tickets.index',
            'agents' => 'agents.index',
            'customers' => 'customers.index',
            'parity' => 'parity.index',
            'coverage' => 'coverage.index',
            'help' => 'help.index',
            default => 'dashboard.index',
        };

        return self::forApp($urls, $capabilities, $routes)->build($activeRoute);
    }

    /**
     * The app's navigation items, for a user who holds these capabilities: what
     * {@see tree()} builds from, and what a host that builds the tree itself
     * from a route name (the Moodle adapter's shared props) binds as its
     * navigation registry. A host that serves only some of the app's routes
     * passes their names, and an item whose route it does not serve is left out.
     *
     * @param Closure(): list<string>|list<string> $capabilities held by the session user, or a closure that answers them when the tree is built
     * @param null|list<string>                    $routes       the route names the host serves, or null for all
     */
    public static function forApp(UrlGeneratorInterface $urls, array|Closure $capabilities, ?array $routes = null): self
    {
        $registry = new self(
            static fn (string $route, array $params): string => $urls->generate($route, $params),
            $capabilities,
        );

        foreach ([
            ['dashboard', 'Dashboard', 'dashboard.index', 'layout-dashboard', 10],
            ['tickets', 'Tickets', 'tickets.index', 'inbox', 20],
            ['agents', 'Agents', 'agents.index', 'users', 30],
            ['customers', 'Customers', 'customers.index', 'building', 40],
            ['parity', 'Dual-ORM parity', 'parity.index', 'columns', 50],
            ['coverage', 'Coverage', 'coverage.index', 'shield-check', 60],
            ['help', 'Help', 'help.index', 'help-circle', 70],
        ] as [$key, $label, $route, $icon, $weight]) {
            if ($routes === null || \in_array($route, $routes, true)) {
                $registry->item($key, $label, $route, icon: $icon, weight: $weight);
            }
        }

        return isset($registry->nodes['coverage']) ? $registry->capability('coverage', 'helpdesk:supervise') : $registry;
    }

    public function group(
        string $key,
        string|Translatable $label,
        ?string $icon = null,
        int $weight = 50,
        ?string $entityType = null,
        ?Emphasis $badgeEmphasis = null,
        ?Tone $tone = null,
    ): static {
        return $this->node($key, $label, $icon, $weight, entityType: $entityType, badgeEmphasis: $badgeEmphasis, tone: $tone);
    }

    public function section(
        string $key,
        string|Translatable $label,
        ?string $icon = null,
        int $weight = 50,
        ?string $entityType = null,
        ?Emphasis $badgeEmphasis = null,
        ?Tone $tone = null,
    ): static {
        return $this->node($key, $label, $icon, $weight, entityType: $entityType, badgeEmphasis: $badgeEmphasis, tone: $tone);
    }

    /**
     * @param array<string, mixed> $routeParams
     *
     * @throws InvalidArgumentException when both or neither of $route and $href are given, when $href is given
     *                                  with a non-empty $routeParams, or when $href is not an absolute lowercase
     *                                  http:// or https:// URL
     */
    public function item(
        string $key,
        string|Translatable $label,
        ?string $route,
        array $routeParams = [],
        ?string $icon = null,
        int $weight = 50,
        ?string $entityType = null,
        ?Emphasis $badgeEmphasis = null,
        ?Tone $tone = null,
        ?string $target = null,
        ?string $href = null,
    ): static {
        $this->assertDestination($key, $route, $routeParams, $href);

        return $this->node($key, $label, $icon, $weight, $route, $routeParams, $href, $entityType, $badgeEmphasis, $tone, $target);
    }

    public function capability(string $nodeKey, string $capability): static
    {
        $this->capabilities[$nodeKey] = $capability;

        return $this;
    }

    public function collapsible(string $groupKey, bool $defaultOpen = false): static
    {
        $this->collapsible[$groupKey] = $defaultOpen;

        return $this;
    }

    public function drilldown(string $nodeKey): static
    {
        $this->drilldown[$nodeKey] = true;

        return $this;
    }

    public function badge(string $nodeKey, Closure $resolver): static
    {
        $this->badges[$nodeKey] = $resolver;

        return $this;
    }

    public function build(string $activeRoute): NavigationTree
    {
        $activeKey = '';
        foreach ($this->nodes as $key => $node) {
            if ($node['route'] === $activeRoute) {
                $activeKey = $key;
            }
        }

        return new NavigationTree(
            tree: $this->children(null, $activeKey),
            activeKey: $activeKey,
        );
    }

    /**
     * @param array<string, mixed> $routeParams
     */
    private function assertDestination(string $key, ?string $route, array $routeParams, ?string $href): void
    {
        if (($route === null) === ($href === null)) {
            throw new InvalidArgumentException(sprintf("Navigation item '%s' needs exactly one of a route or an href.", $key));
        }
        if ($href === null) {
            return;
        }
        if ($routeParams !== []) {
            throw new InvalidArgumentException(sprintf("Navigation item '%s' takes no route parameters with an href.", $key));
        }
        if (preg_match(self::EXTERNAL_HREF, $href) !== 1) {
            throw new InvalidArgumentException(sprintf("Navigation item '%s' href must be an absolute URL starting with http:// or https://.", $key));
        }
    }

    /**
     * @param array<string, mixed> $routeParams
     */
    private function node(
        string $key,
        string|Translatable $label,
        ?string $icon,
        int $weight,
        ?string $route = null,
        array $routeParams = [],
        ?string $href = null,
        ?string $entityType = null,
        ?Emphasis $badgeEmphasis = null,
        ?Tone $tone = null,
        ?string $target = null,
    ): static {
        $dot = strrpos($key, '.');
        $this->nodes[$key] = [
            'key' => $key,
            'label' => $label,
            'icon' => $icon,
            'route' => $route,
            'params' => $routeParams,
            'href' => $href,
            'weight' => $weight,
            'parent' => $dot === false ? null : substr($key, 0, $dot),
            'entityType' => $entityType,
            'badgeEmphasis' => $badgeEmphasis,
            'tone' => $tone,
            'target' => $target,
        ];

        return $this;
    }

    /**
     * @return list<NavigationNode>
     */
    private function children(?string $parent, string $activeKey): array
    {
        $nodes = array_filter($this->nodes, fn (array $node): bool => $node['parent'] === $parent && $this->allowed($node['key']));
        uasort($nodes, static fn (array $a, array $b): int => $a['weight'] <=> $b['weight']);

        $built = [];
        foreach ($nodes as $key => $node) {
            $badge = isset($this->badges[$key]) ? (string) ($this->badges[$key])() : null;
            $built[] = new NavigationNode(
                key: $key,
                label: $node['label'],
                icon: $node['icon'],
                href: $node['href'] ?? ($node['route'] !== null ? ($this->url)($node['route'], $node['params']) : null),
                badge: $badge !== '' ? $badge : null,
                active: $key === $activeKey,
                drilldown: isset($this->drilldown[$key]),
                collapsible: isset($this->collapsible[$key]),
                defaultOpen: $this->collapsible[$key] ?? false,
                children: $this->children($key, $activeKey),
                weight: $node['weight'],
                capability: $this->capabilities[$key] ?? null,
                entityType: $node['entityType'],
                badgeEmphasis: $node['badgeEmphasis'],
                tone: $node['tone'],
                target: $node['target'],
            );
        }

        return $built;
    }

    private function allowed(string $key): bool
    {
        if (!isset($this->capabilities[$key])) {
            return true;
        }

        $this->held ??= $this->heldCapabilities instanceof Closure ? ($this->heldCapabilities)() : $this->heldCapabilities;

        return \in_array($this->capabilities[$key], $this->held, true);
    }
}
