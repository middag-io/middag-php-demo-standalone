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

namespace Middag\Demo\Helpdesk\Translation;

use Middag\Framework\Translation\TranslationProbeInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The help-desk messages: Symfony's trans() in the `helpdesk` domain when the
 * catalogue holds the id (TranslationProbeInterface::has()), the English
 * default otherwise. A host without the catalogue still shows the default.
 */
final readonly class HelpdeskMessages
{
    public const string DOMAIN = 'helpdesk';

    public function __construct(
        private TranslatorInterface $translator,
        private TranslationProbeInterface $probe,
    ) {}

    /**
     * The English XLIFF catalogue of the `helpdesk` domain, next to the
     * domain sources wherever the domain is installed.
     */
    public static function catalogue(): string
    {
        return __DIR__ . '/../translations/helpdesk.en.xlf';
    }

    /**
     * @param array<string, scalar> $parameters
     */
    public function text(string $id, string $default, array $parameters = []): string
    {
        if (!$this->probe->has($id, self::DOMAIN)) {
            return strtr($default, $parameters);
        }

        return $this->translator->trans($id, $parameters, self::DOMAIN);
    }
}
