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

namespace Middag\Demo\Helpdesk\Shell\Standalone\Observability;

use Middag\Framework\Http\Contract\AuthenticatorInterface;
use Middag\Framework\Kernel\Contract\HostComponentContextInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * The standalone debug bar: with debug on, it appends a fixed bar with the
 * component and its asset version, the request, the status, the signed-in user
 * and the elapsed time to every HTML response of the main request. It does nothing when debug is off.
 */
final readonly class DebugCollector
{
    public function __construct(
        private AuthenticatorInterface $authenticator,
        private HostComponentContextInterface $component,
        #[Autowire('%kernel.debug%')]
        private bool $debug,
    ) {}

    #[AsEventListener(event: KernelEvents::RESPONSE, priority: -150)]
    public function __invoke(ResponseEvent $event): void
    {
        $response = $event->getResponse();

        if (!$this->debug || !$event->isMainRequest() || !str_contains((string) $response->headers->get('Content-Type'), 'text/html')) {
            return;
        }

        $response->setContent($this->injectBar((string) $response->getContent(), $event->getRequest(), $response));
    }

    public function injectBar(string $html, Request $request, Response $response): string
    {
        if (!str_contains($html, '</body>')) {
            return $html;
        }

        $user = $this->authenticator->user();
        $started = (float) $request->server->get('REQUEST_TIME_FLOAT', microtime(true));
        $rows = [
            'component' => $this->component->componentName() . ' ' . $this->component->assetVersion(),
            'request' => $request->getMethod() . ' ' . $request->getPathInfo(),
            'status' => (string) $response->getStatusCode(),
            'auth' => \is_array($user) ? (string) ($user['attributes']['email'] ?? $user['id'] ?? '') : 'anonymous',
            'time' => sprintf('%.1f ms', (microtime(true) - $started) * 1000),
        ];

        $items = '';
        foreach ($rows as $key => $value) {
            $items .= '<span style="margin-right:18px"><b>' . htmlspecialchars($key) . ':</b> ' . htmlspecialchars($value) . '</span>';
        }

        $bar = '<div data-testid="debug-bar" style="position:fixed;bottom:0;left:0;right:0;z-index:99999;'
            . 'background:#0f172a;color:#5eead4;font:12px/1.7 ui-monospace,SFMono-Regular,monospace;'
            . 'padding:6px 14px;border-top:2px solid #2dd4bf">'
            . '<b style="color:#2dd4bf">middag debug</b> &nbsp; ' . $items
            . '</div>';

        return str_replace('</body>', $bar . '</body>', $html);
    }
}
