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

namespace local_helpdeskfixture\app;

use Middag\Framework\Http\Attribute\Auth;
use Middag\Framework\Http\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The fixture's one page: it names the component that answered.
 */
#[Auth(capabilities: [ViewCapability::KEY])]
final class FixtureController extends AbstractController
{
    #[Route('/ping', name: 'fixture.ping', methods: ['GET'])]
    public function ping(): JsonResponse
    {
        return new JsonResponse(['component' => Kernel::COMPONENT]);
    }
}
