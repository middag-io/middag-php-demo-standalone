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

use Middag\Framework\Kernel\Contract\MaintenanceGateInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Answers 503 while the maintenance gate is closed, before the session, the
 * rate limiter and the router. It reads no request body and changes no state.
 */
final readonly class MaintenanceListener
{
    public function __construct(private MaintenanceGateInterface $gate) {}

    #[AsEventListener(event: KernelEvents::REQUEST, priority: 255)]
    public function __invoke(RequestEvent $event): void
    {
        if (!$event->isMainRequest() || !$this->gate->isUnderMaintenance()) {
            return;
        }

        $event->setResponse(new Response(
            '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Maintenance</title></head><body><h1 data-testid="maintenance-title">Down for maintenance</h1><p>The help desk is back in a few minutes.</p></body></html>',
            Response::HTTP_SERVICE_UNAVAILABLE,
            ['Content-Type' => 'text/html; charset=UTF-8', 'Retry-After' => '60'],
        ));
    }
}
