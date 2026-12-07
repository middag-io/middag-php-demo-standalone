<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 MIDDAG

declare(strict_types=1);

namespace Middag\Demo\Helpdesk\Shell\Moodle\Translation;

use Middag\Framework\Translation\TranslationProbeInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Decorates the adapter's translator for the domain's translation domain.
 *
 * MoodleTranslator reads any domain other than null, `messages` and
 * `validators` as a component name (MDL-028), so the domain `helpdesk` would
 * name a component that does not exist. This decorator passes `helpdesk` as
 * null, the plugin's own component, and every other domain unchanged.
 */
final readonly class HelpdeskDomainTranslator implements TranslatorInterface, TranslationProbeInterface
{
    /** The translation domain the domain code passes. */
    public const string DOMAIN = 'helpdesk';

    public function __construct(
        private TranslatorInterface&TranslationProbeInterface $inner,
    ) {}

    public function trans(string $id, array $parameters = [], ?string $domain = null, ?string $locale = null): string
    {
        return $this->inner->trans($id, $parameters, self::component($domain), $locale);
    }

    public function getLocale(): string
    {
        return $this->inner->getLocale();
    }

    public function has(string $id, ?string $domain = null, ?string $locale = null): bool
    {
        return $this->inner->has($id, self::component($domain), $locale);
    }

    private static function component(?string $domain): ?string
    {
        return $domain === self::DOMAIN ? null : $domain;
    }
}
