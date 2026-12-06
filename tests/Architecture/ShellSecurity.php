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

namespace Middag\Demo\Helpdesk\Tests\Architecture;

use Middag\Framework\Http\Contract\AuthenticatorInterface;
use Middag\Framework\Http\Contract\CapabilityCheckerInterface;
use Middag\Framework\Http\EventListener\RouteAccessListener;
use Middag\Framework\Http\Security\AccessGate;
use Middag\Framework\Http\Security\CsrfTokenVerifierInterface;
use PhpToken;
use ReflectionFunction;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * The rules of DEMO-002 "Rules for every shell" that a shell file breaks by
 * itself: a security port implemented, extended, decorated or re-aliased; a
 * call outside its row; a dynamic call; login() or logout() outside the
 * standalone LoginController; an access opt-out; a listener outside rule 5;
 * an identity change or a filter that routes around the checker. Every check
 * returns the problems of one file, so the same code runs over the shells and
 * over the fixtures.
 */
final class ShellSecurity
{
    /** The security ports, the gate and the route access listener. */
    public const array PORTS = [
        AuthenticatorInterface::class,
        CapabilityCheckerInterface::class,
        CsrfTokenVerifierInterface::class,
        AccessGate::class,
        RouteAccessListener::class,
    ];

    /** The service ids of the gate and the listener, which a shell never names. */
    public const array PORT_IDS = ['middag.access_gate', 'middag.listener.route_access'];

    /** The standalone file that may call login() and logout() and opt out of login. */
    public const string LOGIN_CONTROLLER = 'shells/standalone/src/Http/LoginController.php';

    /** The only shell listener on kernel.request. */
    public const string MAINTENANCE_LISTENER = 'shells/standalone/src/Http/MaintenanceListener.php';

    /** Identity changes a row never lists and no shell file calls. */
    public const array IDENTITY_CHANGES = [
        'wp_set_current_user', 'wp_set_auth_cookie', 'wp_signon', 'wp_authenticate',
        'complete_user_login', 'authenticate_user_login', 'core\session\manager::set_user', '::loginas',
    ];

    /** Filters that route around the checker: no row lists them, no shell file holds them as a string. */
    public const array BYPASS_FILTERS = ['user_has_cap', 'map_meta_cap', 'determine_current_user', 'rest_authentication_errors', 'nonce_life'];

    /** Container calls that decorate, re-alias or remove a service or a listener. */
    private const array REWIRING_CALLS = ['decorate', 'setdecoratedservice', 'alias', 'setalias', 'removedefinition', 'removealias', 'removelistener', 'removesubscriber', 'addlistener', 'set', 'register'];

    /** Internal functions that touch the process, the request or the host: a row lists them. */
    private const array SENSITIVE_FUNCTIONS = [
        'getenv', 'putenv', 'header', 'header_remove', 'setcookie', 'setrawcookie', 'define', 'ini_set',
        'exec', 'shell_exec', 'system', 'passthru', 'proc_open', 'popen', 'mail',
        'set_error_handler', 'set_exception_handler', 'register_shutdown_function',
    ];

    /** Namespaces whose functions and static methods are the stack's own. */
    private const array OWN_NAMESPACES = ['middag\\', 'symfony\\', 'psr\\'];

    /**
     * @return list<string>
     */
    public static function portProblems(PhpFacts $facts): array
    {
        $problems = [];

        foreach ([...$facts->implements, ...$facts->extends] as $parent) {
            if (\in_array($parent, self::PORTS, true)) {
                $problems[] = 'implements or extends ' . PhpFacts::shortName($parent);
            }
        }

        $named = array_values(array_intersect(self::PORTS, $facts->names));
        $rewires = array_filter($facts->methodCalls, static fn (array $call): bool => \in_array(strtolower($call['method']), self::REWIRING_CALLS, true));
        if ($named !== [] && $rewires !== []) {
            $problems[] = 'rewires ' . PhpFacts::shortName($named[0]) . ' in the container';
        }

        foreach ($facts->strings as $string) {
            if (\in_array($string, self::PORT_IDS, true)) {
                $problems[] = 'names the service ' . $string;
            }
        }

        return $problems;
    }

    /**
     * The host checks of a file: non-internal functions outside the stack, the
     * sensitive internal functions, static calls on classes outside the stack,
     * require, include, exit and the superglobals.
     *
     * @return list<string> normalised as a row's "Calls" item
     */
    public static function hostCalls(PhpFacts $facts): array
    {
        $calls = [];

        foreach ($facts->calls as $call) {
            if (self::own($call)) {
                continue;
            }

            if (\in_array($call, self::SENSITIVE_FUNCTIONS, true) || str_starts_with($call, 'session_') || !\function_exists($call) || !(new ReflectionFunction($call))->isInternal()) {
                $calls[] = $call;
            }
        }

        foreach ($facts->methodCalls as $call) {
            if ($call['static'] && !self::own(strtolower($call['class'])) && !str_starts_with(strtolower($call['class']), 'middag\\')) {
                $calls[] = strtolower($call['class']) . '::' . strtolower($call['method']);
            }
        }

        return array_values(array_unique([...$calls, ...$facts->constructs]));
    }

    /**
     * @param list<string> $allowed the row's "Calls", normalised
     *
     * @return list<string>
     */
    public static function callProblems(PhpFacts $facts, array $allowed): array
    {
        $problems = [];

        foreach (self::hostCalls($facts) as $call) {
            if (!\in_array($call, $allowed, true)) {
                $problems[] = 'calls ' . $call . ' outside its row';
            }
        }

        foreach (self::hostCalls($facts) as $call) {
            foreach (self::IDENTITY_CHANGES as $identity) {
                if ($call === $identity || (str_starts_with($identity, '::') && str_ends_with($call, $identity))) {
                    $problems[] = 'changes the identity with ' . $call;
                }
            }
        }

        foreach ($facts->strings as $string) {
            if (\in_array($string, self::BYPASS_FILTERS, true)) {
                $problems[] = 'holds the filter name ' . $string;
            }
        }

        return $problems;
    }

    /**
     * @return list<string> a row's "Calls" cell as normalised items
     */
    public static function rowCalls(string $cell): array
    {
        preg_match_all('/`([^`]+)`/', $cell, $items);

        return array_values(array_map(static function (string $item): string {
            $item = ltrim(preg_replace('/\(\)$/', '', trim($item)) ?? '', '\\');
            $item = str_starts_with($item, '$') ? $item : strtolower($item);

            return match ($item) {
                'require_once' => 'require',
                'include_once' => 'include',
                'die' => 'exit',
                default => $item,
            };
        }, $items[1]));
    }

    /**
     * @return list<string> the identity changes and bypass filters a row lists
     */
    public static function forbiddenRowCalls(string $cell): array
    {
        $problems = [];

        foreach (self::rowCalls($cell) as $call) {
            foreach ([...self::IDENTITY_CHANGES, ...self::BYPASS_FILTERS] as $forbidden) {
                if ($call === $forbidden || (str_starts_with($forbidden, '::') && str_ends_with($call, $forbidden))) {
                    $problems[] = $call;
                }
            }
        }

        return $problems;
    }

    /**
     * @return list<string>
     */
    public static function dynamicCallProblems(string $path): array
    {
        $tokens = array_values(array_filter(PhpToken::tokenize((string) file_get_contents($path)), static fn (PhpToken $t): bool => !$t->isIgnorable()));
        $problems = [];

        foreach ($tokens as $i => $token) {
            $previous = $tokens[$i - 1] ?? null;
            $next = $tokens[$i + 1] ?? null;
            $afterNext = $tokens[$i + 2] ?? null;

            if ($token->is(T_VARIABLE) && $next?->text === '(' && !$previous?->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_FN])) {
                $problems[] = 'calls the variable function ' . $token->text . '()';
            }

            if ($token->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON]) && ($next?->is(T_VARIABLE) || $next?->text === '{') && ($afterNext?->text === '(' || $next?->text === '{')) {
                $problems[] = 'calls a variable ' . ($token->is(T_DOUBLE_COLON) ? 'static ' : '') . 'method';
            }

            if ($token->is(T_NEW) && ($next?->is(T_VARIABLE) || $next?->text === '(')) {
                $problems[] = 'calls new on a variable';
            }

            if ($token->is([T_STRING, T_NAME_FULLY_QUALIFIED]) && \in_array(strtolower(ltrim($token->text, '\\')), ['call_user_func', 'call_user_func_array'], true) && $next?->text === '(' && ($afterNext?->is(T_CONSTANT_ENCAPSED_STRING) || $afterNext?->text === '[')) {
                $problems[] = 'calls ' . strtolower(ltrim($token->text, '\\')) . ' with a string';
            }
        }

        return array_values(array_unique($problems));
    }

    /**
     * @param string $relative path from the project root
     *
     * @return list<string>
     */
    public static function loginProblems(PhpFacts $facts, string $relative): array
    {
        if ($relative === self::LOGIN_CONTROLLER) {
            return [];
        }

        $problems = [];
        foreach ($facts->methodCalls as $call) {
            if (\in_array(strtolower($call['method']), ['login', 'logout'], true)) {
                $problems[] = 'calls ' . $call['method'] . '() outside the standalone LoginController';
            }
        }

        return array_values(array_unique($problems));
    }

    /**
     * @return list<string>
     */
    public static function optOutProblems(PhpFacts $facts, string $relative): array
    {
        $problems = [];

        foreach ($facts->attributes as $attribute) {
            $short = PhpFacts::shortName($attribute['name']);
            $source = preg_replace('/\s+/', '', $attribute['source']) ?? '';

            if ($short === 'Auth' && str_contains($source, 'login:false') && str_starts_with($relative, 'shells/') && $relative !== self::LOGIN_CONTROLLER) {
                $problems[] = 'declares #[Auth(login: false)] outside the standalone LoginController';
            }

            if ($short === 'Csrf' && str_contains($source, 'disabled:true')) {
                $problems[] = 'declares #[Csrf(disabled: true)]';
            }

            if ($short === 'Cors') {
                $problems[] = 'declares #[Cors]';
            }
        }

        return $problems;
    }

    /**
     * @return list<string>
     */
    public static function listenerProblems(PhpFacts $facts, string $relative): array
    {
        $problems = [];

        if (\in_array(EventSubscriberInterface::class, $facts->implements, true)) {
            $problems[] = 'declares an event subscriber';
        }

        foreach ($facts->attributes as $attribute) {
            if (PhpFacts::shortName($attribute['name']) !== 'AsEventListener') {
                continue;
            }

            $source = $attribute['source'];
            if (preg_match('/kernel\.(controller|controller_arguments|view)\b|KernelEvents::(CONTROLLER|CONTROLLER_ARGUMENTS|VIEW)\b/', $source) === 1) {
                $problems[] = 'listens on kernel.controller, kernel.controller_arguments or kernel.view';
            }

            if (preg_match('/kernel\.request\b|KernelEvents::REQUEST\b/', $source) === 1 && $relative !== self::MAINTENANCE_LISTENER) {
                $problems[] = 'listens on kernel.request outside MaintenanceListener';
            }
        }

        return $problems;
    }

    private static function own(string $name): bool
    {
        foreach (self::OWN_NAMESPACES as $namespace) {
            if (str_starts_with($name, $namespace)) {
                return true;
            }
        }

        return false;
    }
}
