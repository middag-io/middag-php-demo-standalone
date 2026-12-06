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

namespace Middag\Demo\Helpdesk\Tests\Support\Access;

use Middag\Framework\Http\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Test-only controller with no #[Auth]: with the session authenticator bound,
 * the framework's access default must still require a login for it.
 */
final class UndeclaredProbeController extends AbstractController
{
    public const string PATH = '/_test/undeclared';

    #[Route(self::PATH, name: 'test.undeclared', methods: ['GET'])]
    public function index(): JsonResponse
    {
        return new JsonResponse(['reached' => true]);
    }
}
