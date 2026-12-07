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

namespace Middag\Demo\Helpdesk\Http;

use Middag\Demo\Helpdesk\Http\Concerns\RendersPages;
use Middag\Demo\Helpdesk\Page\HelpPage;
use Middag\Framework\Http\Attribute\Auth;
use Middag\Framework\Http\Controller\AbstractController;
use Middag\Framework\Http\Inertia\InertiaResponse;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Help / about — the `immersive` shell showcase.
 *
 * Three blocks: a markdown_panel (the demo walkthrough), an empty_state (a
 * first-use nudge with a CTA — emitted via the generic block() escape hatch so
 * the CTA is the object shape `{label, href}` the React block reads, which the
 * typed emptyState() string `cta` arg cannot express), and an action_grid of
 * quick links into the rest of the demo.
 */
#[Auth(login: false)]
final class HelpController extends AbstractController
{
    use RendersPages;

    public function __construct(
        private readonly HelpPage $helpPage,
    ) {}

    #[Route('/help', name: 'help.index', methods: ['GET'])]
    public function index(): InertiaResponse
    {
        return $this->page($this->helpPage->build());
    }
}
