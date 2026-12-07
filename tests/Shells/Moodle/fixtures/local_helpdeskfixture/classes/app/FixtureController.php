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
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The fixture's pages. `/ping` names the component that answered, on a GET
 * and on a POST (which passes the CSRF check without touching the session).
 * `/note` keeps a value in the fixture's session and flashes a message on a
 * POST, and a GET reads both back: the probe that the fixture's session and
 * flash survive a POST of the help desk on the same site.
 */
#[Auth(capabilities: [ViewCapability::KEY])]
final class FixtureController extends AbstractController
{
    public const string NOTE_SAVED = 'Note saved.';

    #[Route('/ping', name: 'fixture.ping', methods: ['GET', 'POST'])]
    public function ping(Request $request): JsonResponse
    {
        return new JsonResponse(['component' => Kernel::COMPONENT, 'method' => $request->getMethod()]);
    }

    #[Route('/note', name: 'fixture.note.save', methods: ['POST'])]
    public function saveNote(Request $request): RedirectResponse
    {
        $request->getSession()->set('note', (string) $request->request->get('note', ''));
        $this->flash('success', self::NOTE_SAVED);

        return $this->redirectToRoute('fixture.note', [], Response::HTTP_SEE_OTHER);
    }

    #[Route('/note', name: 'fixture.note', methods: ['GET'])]
    public function note(Request $request): JsonResponse
    {
        $session = $request->getSession();

        return new JsonResponse([
            'component' => Kernel::COMPONENT,
            'note' => $session->get('note'),
            'flash' => $session instanceof FlashBagAwareSessionInterface ? $session->getFlashBag()->get('success') : [],
        ]);
    }
}
