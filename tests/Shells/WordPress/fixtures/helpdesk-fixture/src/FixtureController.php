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

namespace HelpdeskFixture;

use Middag\Framework\Http\Attribute\Auth;
use Middag\Framework\Http\Controller\AbstractController;
use Middag\Framework\Http\Security\CsrfTokenShareListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The fixture's one page, served behind its admin page. A GET names the
 * component that answered and hands out the token the framework shared for
 * the request (the nonce of the fixture's page action,
 * `helpdesk-fixture:middag`, which a page gets as its `csrfToken` prop), so a
 * test sends it back on a POST; a POST that passes the CSRF check names the
 * component too.
 */
#[Auth(capabilities: [ViewCapability::KEY])]
final class FixtureController extends AbstractController
{
    #[Route('/ping', name: 'fixture.ping', methods: ['GET', 'POST'])]
    public function ping(Request $request): JsonResponse
    {
        return new JsonResponse([
            'component' => Kernel::COMPONENT,
            'method' => $request->getMethod(),
            'token' => $request->attributes->get(CsrfTokenShareListener::REQUEST_ATTRIBUTE),
        ]);
    }
}
