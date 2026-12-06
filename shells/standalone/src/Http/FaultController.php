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

use Middag\Demo\Helpdesk\Security\SuperviseCapability;
use Middag\Demo\Helpdesk\Shell\Standalone\Config\DemoEnv;
use Middag\Demo\Helpdesk\Shell\Standalone\Mail\CaptureMailTransport;
use Middag\Framework\Http\Attribute\Auth;
use Middag\Framework\Http\Controller\AbstractController;
use RuntimeException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\When;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Routes that prove the standalone error renderer and the outbox. Registered
 * only in `dev` and `test`; each action answers 404 unless `DEMO_FAULT_MODE=1`.
 */
#[When('dev')]
#[When('test')]
#[Auth(capabilities: [SuperviseCapability::KEY])]
final class FaultController extends AbstractController
{
    public function __construct(
        #[Autowire('%kernel.project_dir%/var/mail')]
        private readonly string $outbox,
    ) {}

    #[Route('/_test/crash', name: 'fault.crash', methods: ['GET'])]
    public function crash(): never
    {
        $this->guard();

        throw new RuntimeException('The fault server crash route was called.');
    }

    #[Route('/_test/outbox', name: 'fault.outbox', methods: ['GET'])]
    public function outbox(): JsonResponse
    {
        $this->guard();

        return $this->jsonResponse(['data' => CaptureMailTransport::captured($this->outbox)]);
    }

    private function guard(): void
    {
        if (!DemoEnv::flag('DEMO_FAULT_MODE')) {
            throw new NotFoundHttpException();
        }
    }
}
