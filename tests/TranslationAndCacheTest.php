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

namespace Middag\Demo\Helpdesk\Tests;

use Middag\Demo\Helpdesk\Form\TicketForm;
use Middag\Demo\Helpdesk\Tests\Support\DemoTestCase;
use Middag\Demo\Helpdesk\Translation\HelpdeskMessages;
use Middag\Framework\Translation\TranslationProbeInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The help-desk catalogue reaches Symfony's translator (trans() and the
 * has() probe), the validator messages stay in it, and the ticket form keeps
 * its SLA options in the Contracts cache.
 *
 * @internal
 */
#[CoversNothing]
final class TranslationAndCacheTest extends DemoTestCase
{
    #[Test]
    public function theCatalogueAnswersHasAndTrans(): void
    {
        $probe = $this->service(TranslationProbeInterface::class);

        self::assertTrue($probe->has('ticket_closed', HelpdeskMessages::DOMAIN));
        self::assertFalse($probe->has('ticket_archived', HelpdeskMessages::DOMAIN));
        self::assertSame('Ticket closed.', $this->service(TranslatorInterface::class)->trans('ticket_closed', [], HelpdeskMessages::DOMAIN));
        self::assertSame('This value should not be blank.', $this->service(TranslatorInterface::class)->trans('This value should not be blank.', [], 'validators'));
    }

    #[Test]
    public function aMissingIdFallsBackToTheDefault(): void
    {
        $messages = $this->service(HelpdeskMessages::class);

        self::assertSame('Ticket updated.', $messages->text('ticket_updated', 'unused default'));
        self::assertSame('Ticket 7 archived.', $messages->text('ticket_archived', 'Ticket %id% archived.', ['%id%' => 7]));
    }

    #[Test]
    public function theTicketFormCachesItsSlaOptions(): void
    {
        $cache = $this->service(CacheInterface::class);
        $calls = 0;
        $cache->get(TicketForm::SLA_OPTIONS_CACHE_KEY, static function () use (&$calls): array {
            ++$calls;

            return [99 => 'Cached (low)'];
        });

        $schema = serialize($this->service(TicketForm::class)->schema());

        self::assertSame(1, $calls, 'the form read the cached options, not the repository');
        self::assertStringContainsString('Cached (low)', $schema);
    }
}
