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

use Middag\Demo\Helpdesk\Security\AccessCapability;
use Middag\Demo\Helpdesk\Security\SuperviseCapability;
use Middag\Framework\Http\Auth\CapabilityRequirement;
use Middag\Framework\Http\Contract\AuthenticatorInterface;
use Middag\Framework\Http\Contract\CapabilityCheckerInterface;
use Middag\Framework\Http\Inertia\SharedPropsProviderInterface;
use Middag\Ui\Navigation\NavigationTree;
use Middag\Ui\Shared\Enum\ThemeMode;
use Middag\Ui\Shared\ValueObject\Identity;
use Middag\Ui\Shared\ValueObject\SharedAuth;
use Middag\Ui\Shared\ValueObject\SharedTheme;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RouteCollection;

/**
 * The help desk's Inertia shared props: the signed-in user as the ui
 * SharedAuth, the app navigation, the locale and the theme. It depends only on
 * framework and ui contracts and the request, so it lives in the domain and
 * serves every composition that has an authenticator and a URL generator.
 * Autoconfigured with the shared props tag; the values that cost anything are
 * closures, resolved once when the page is built.
 */
final readonly class HelpdeskSharedPropsProvider implements SharedPropsProviderInterface
{
    public function __construct(
        private AuthenticatorInterface $authenticator,
        private UrlGeneratorInterface $urls,
        private CapabilityCheckerInterface $checker,
        private RouteCollection $routes,
    ) {}

    public function provide(Request $request): array
    {
        return [
            // The authenticated session record as the ui SharedAuth; a guest has none.
            'auth' => function (): ?SharedAuth {
                $record = $this->authenticator->user();

                if (!\is_array($record)) {
                    return null;
                }

                $attributes = $this->attributes($record);
                $email = (string) ($attributes['email'] ?? '');

                return new SharedAuth(
                    identity: new Identity(id: (string) ($record['id'] ?? ''), name: (string) ($attributes['name'] ?? ''), email: $email !== '' ? $email : null),
                    capabilities: $this->capabilities(),
                    logoutUrl: $this->urls->generate('logout'),
                );
            },
            // The app navigation, only for a signed-in user (the login page uses
            // the chromeless auth shell).
            'navigation' => function () use ($request): NavigationTree {
                $record = $this->authenticator->user();

                if (!\is_array($record)) {
                    return new NavigationTree();
                }

                return HelpdeskNavigationRegistry::tree($this->urls, $this->capabilities(), $request->getPathInfo(), array_keys($this->routes->all()));
            },
            'locale' => 'en',
            'theme' => static fn (): SharedTheme => new SharedTheme(ThemeMode::Light),
        ];
    }

    /**
     * @param array<mixed> $record
     *
     * @return array<mixed>
     */
    private function attributes(array $record): array
    {
        return \is_array($record['attributes'] ?? null) ? $record['attributes'] : [];
    }

    /**
     * The domain capability keys the current user holds, asked of the checker
     * port, so every target answers through its own checker.
     *
     * @return list<string>
     */
    private function capabilities(): array
    {
        return array_values(array_filter(
            [AccessCapability::KEY, SuperviseCapability::KEY],
            fn (string $key): bool => $this->checker->isGranted(CapabilityRequirement::from($key)),
        ));
    }
}
