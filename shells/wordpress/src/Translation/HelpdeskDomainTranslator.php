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

namespace Middag\Demo\Helpdesk\Shell\WordPress\Translation;

use Middag\Demo\Helpdesk\Shell\WordPress\Kernel;
use Middag\Framework\Translation\TranslationProbeInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Decorates the adapter's translator for the domain's translation domain.
 *
 * WpTranslator reads no domain but null, `messages`, `validators`, the
 * text domain and its extra domains (WP-012), so the domain `helpdesk` would
 * never be translated. This decorator passes `helpdesk` as the plugin's text
 * domain and every other domain unchanged.
 */
final readonly class HelpdeskDomainTranslator implements TranslatorInterface, TranslationProbeInterface
{
    /** The translation domain the domain code passes. */
    public const string DOMAIN = 'helpdesk';

    public function __construct(
        private TranslationProbeInterface&TranslatorInterface $inner,
    ) {}

    public function trans(string $id, array $parameters = [], ?string $domain = null, ?string $locale = null): string
    {
        return $this->inner->trans($id, $parameters, $this->textDomain($domain), $locale);
    }

    public function getLocale(): string
    {
        return $this->inner->getLocale();
    }

    public function has(string $id, ?string $domain = null, ?string $locale = null): bool
    {
        return $this->inner->has($id, $this->textDomain($domain), $locale);
    }

    private function textDomain(?string $domain): ?string
    {
        return $domain === self::DOMAIN ? Kernel::COMPONENT : $domain;
    }
}
