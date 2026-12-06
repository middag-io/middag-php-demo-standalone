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

namespace Middag\Demo\Helpdesk\Shell\Standalone\Hook;

use Middag\Framework\Kernel\Contract\HookfileLoaderInterface;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Loads the demo's hookfiles: plain PHP files under hooks/ that register hooks
 * through the HookFacade when included. The framework's own HookfileLoader is
 * internal, so the demo implements the @api contract directly.
 */
#[AutoconfigureTag('middag.host_entry')]
final readonly class DemoHookfileLoader implements HookfileLoaderInterface
{
    public function __construct(
        #[Autowire('%kernel.project_dir%/hooks')]
        private string $directory,
    ) {}

    public function discover(): array
    {
        $files = glob($this->directory . '/*.php');

        if ($files === false) {
            return [];
        }
        sort($files);

        return $files;
    }

    public function load(string $path): bool
    {
        if (!is_file($path) || !str_starts_with((string) realpath($path), (string) realpath($this->directory))) {
            return false;
        }

        // require, not require_once: each kernel boot gets a fresh hook
        // manager, so the file registers its hooks again.
        require $path;

        return true;
    }
}
