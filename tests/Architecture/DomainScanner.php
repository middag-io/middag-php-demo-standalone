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

use Middag\Framework\Http\Security\AccessGate;
use Middag\Framework\Kernel\Contract\FacadeInterface;
use PhpToken;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use ReflectionFunction;
use SplFileInfo;

/**
 * Reads PHP source with the tokenizer and reports what DEMO-001 ("The
 * architecture tests") refuses in `domain/`. Every problem starts with its
 * category in brackets, so each test of DomainIsHostFreeTest reads one list:
 *
 * - `[name]` a name outside the allowed namespaces or a non-internal global class;
 * - `[refused]` a refused framework or Symfony name inside the allowed ones;
 * - `[facade]` a facade namespace or a class that implements FacadeInterface;
 * - `[call]` a refused call (method, host or refused internal function, remote literal);
 * - `[construct]` a refused language construct (global, superglobal, eval, exit, require...);
 * - `[constant]` a global constant PHP itself does not define;
 * - `[string]` a refused string literal or the `capabilities` offset;
 * - `[shape]` a file that declares no symbol.
 */
final class DomainScanner
{
    /** Name prefixes a domain file may use. */
    private const array ALLOWED = ['Middag\Framework\\', 'Middag\Ui\\', 'Symfony\Component\\', 'Symfony\Contracts\\', 'Psr\\', 'Middag\Demo\Helpdesk\\'];

    /** Prefixes refused even inside the allowed names. */
    private const array REFUSED_PREFIXES = [
        'Middag\Demo\Helpdesk\Shell\\',
        'Middag\Framework\Runtime\\',
        AccessGate::class,
        'Symfony\Component\PasswordHasher\\',
        'Symfony\Component\Console\\',
        'Symfony\Component\Dotenv\\',
        'Symfony\Component\HttpClient\\',
        'Symfony\Component\Security\\',
        'Symfony\Component\HttpFoundation\Session\Storage\\',
        'Symfony\Component\Process\\',
        'Symfony\Component\Messenger\Bridge\\',
        'Symfony\Component\Mailer\Transport\\',
    ];

    /** Framework classes refused by short name. */
    private const array REFUSED_SHORT_NAMES = ['SessionAuthenticator', 'SessionCapabilityChecker', 'SymfonyCsrfTokenVerifier', 'PdoConnectionAdapter', 'RouteAccessListener'];

    private const string FACADE_PREFIX = 'Middag\Framework\Kernel\Facade\\';

    /** Internal functions refused by name. */
    private const array REFUSED_FUNCTIONS = [
        'getenv', 'putenv', 'header', 'header_remove', 'setcookie', 'setrawcookie', 'fsockopen', 'pfsockopen', 'stream_socket_client', 'mail',
        'exec', 'shell_exec', 'system', 'passthru', 'proc_open', 'popen', 'unserialize', 'crypt', 'call_user_func', 'call_user_func_array',
        'constant', 'defined', 'function_exists', 'class_exists', 'pcntl_exec', 'mb_send_mail', 'ini_set', 'spl_autoload_register',
        'register_shutdown_function',
    ];

    /** Internal function prefixes refused. */
    private const array REFUSED_FUNCTION_PREFIXES = ['session_', 'curl_', 'password_', 'socket_'];

    /** Methods refused on any receiver. */
    private const array REFUSED_METHODS = ['getservice', 'isrequestvalid', 'login', 'logout'];

    /** Functions that must not read a remote or wrapper literal. */
    private const array STREAM_FUNCTIONS = ['file_get_contents', 'fopen', 'copy'];

    private const array STREAM_SCHEMES = ['http://', 'https://', 'ftp://', 'php://', 'phar://', 'data:'];

    private const array SUPERGLOBALS = ['$GLOBALS', '$_SESSION', '$_GET', '$_POST', '$_COOKIE', '$_SERVER', '$_FILES', '$_ENV', '$_REQUEST'];

    /** Host constant names, also refused as string literals. */
    private const array HOST_CONSTANTS = ['ABSPATH', 'WPINC', 'WP_DEBUG', 'WP_CONTENT_DIR', 'MOODLE_INTERNAL', 'CLI_SCRIPT'];

    /** String literal prefixes refused. */
    private const array REFUSED_STRING_PREFIXES = ['wp_', 'WP_', 'core\\', 'local_middag', 'moodle_'];

    /** Tokens after which a bare word is not a constant read. */
    private const array NOT_A_CONSTANT_BEFORE = [
        T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_CONST, T_CASE, T_FUNCTION, T_NEW, T_CLASS, T_INTERFACE,
        T_TRAIT, T_ENUM, T_EXTENDS, T_IMPLEMENTS, T_INSTANCEOF, T_USE, T_NAMESPACE, T_GOTO, T_INSTEADOF, T_AS,
    ];

    /** Tokens of a type between `static` and a property name. */
    private const array TYPE_TOKENS = [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_ARRAY, T_CALLABLE];

    /**
     * @return list<string> the problems of every PHP file under the directory
     */
    public static function scanDirectory(string $directory): array
    {
        $problems = [];
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS));

        foreach ($files as $file) {
            if ($file instanceof SplFileInfo && $file->getExtension() === 'php') {
                $relative = substr($file->getPathname(), \strlen($directory) + 1);

                foreach (self::scanFile($file->getPathname(), str_starts_with($relative, 'translations/')) as $problem) {
                    $problems[] = $relative . ': ' . $problem;
                }
            }
        }

        sort($problems);

        return $problems;
    }

    /**
     * @param bool $catalogue the file is a translation catalogue, which returns an array and declares no symbol
     *
     * @return list<string>
     */
    public static function scanFile(string $path, bool $catalogue = false): array
    {
        $tokens = array_values(array_filter(
            PhpToken::tokenize((string) file_get_contents($path)),
            static fn (PhpToken $token): bool => !$token->is([T_WHITESPACE, T_COMMENT, T_DOC_COMMENT, T_OPEN_TAG]),
        ));
        $problems = [];
        $namespace = '';
        $uses = [];
        $declaresSymbol = false;
        $checkerNames = self::capabilityCheckerNames($tokens);

        foreach ($tokens as $i => $token) {
            $previous = $tokens[$i - 1] ?? null;
            $next = $tokens[$i + 1] ?? null;

            if ($token->is(T_NAMESPACE) && $next !== null && $next->is([T_NAME_QUALIFIED, T_STRING])) {
                $namespace = $next->text;

                continue;
            }

            if ($token->is([T_CLASS, T_INTERFACE, T_TRAIT, T_ENUM]) && $next !== null && $next->is(T_STRING) && ($previous === null || !$previous->is(T_DOUBLE_COLON))) {
                $declaresSymbol = true;
            }

            if ($token->is(T_USE) && $next !== null && $next->is([T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_STRING]) && self::depth($tokens, $i) === 0) {
                $name = ltrim($next->text, '\\');
                $alias = substr($name, (int) strrpos('\\' . $name, '\\'));
                if (isset($tokens[$i + 2], $tokens[$i + 3]) && $tokens[$i + 2]->is(T_AS)) {
                    $alias = $tokens[$i + 3]->text;
                }
                $uses[strtolower($alias)] = $name;
                $problems = [...$problems, ...self::checkName($name)];
            }

            if ($token->is(T_NAME_FULLY_QUALIFIED) && ($next === null || $next->text !== '(' || ($previous !== null && $previous->is(T_NEW)))) {
                $problems = [...$problems, ...self::checkName(ltrim($token->text, '\\'))];
            }

            if ($token->is([T_STRING, T_NAME_QUALIFIED]) && $previous !== null && $previous->is([T_NEW, T_EXTENDS, T_IMPLEMENTS, T_INSTANCEOF]) || ($token->is([T_STRING, T_NAME_QUALIFIED]) && $next !== null && $next->is(T_DOUBLE_COLON))) {
                $problems = [...$problems, ...self::checkFacade(self::resolve($token->text, $namespace, $uses))];
            }

            $problems = [...$problems, ...self::checkConstruct($tokens, $i)];
            $problems = [...$problems, ...self::checkCall($tokens, $i, $namespace, $checkerNames)];
            $problems = [...$problems, ...self::checkConstant($tokens, $i)];
            $problems = [...$problems, ...self::checkString($tokens, $i)];
        }

        if ($catalogue) {
            $start = 0;
            if (isset($tokens[0]) && $tokens[0]->is(T_DECLARE)) {
                while (isset($tokens[$start]) && $tokens[$start]->text !== ';') {
                    ++$start;
                }
                ++$start;
            }

            if (!isset($tokens[$start], $tokens[$start + 1]) || !$tokens[$start]->is(T_RETURN) || !$tokens[$start + 1]->is(T_ARRAY) && $tokens[$start + 1]->text !== '[') {
                $problems[] = '[shape] a catalogue file must return an array literal';
            }
        } elseif (!$declaresSymbol) {
            $problems[] = '[shape] declares no class, interface, trait or enum';
        }

        return array_values(array_unique($problems));
    }

    /**
     * @return list<string>
     */
    private static function checkName(string $name): array
    {
        if (!str_contains($name, '\\')) {
            if (class_exists($name, false) || interface_exists($name, false) || enum_exists($name, false) || trait_exists($name, false)) {
                if ((new ReflectionClass($name))->isInternal()) {
                    return [];
                }
            }

            return ['[name] names ' . $name . ', a global name (class or constant) that is not internal to PHP'];
        }

        if (array_filter(self::ALLOWED, static fn (string $prefix): bool => str_starts_with($name, $prefix)) === []) {
            return ['[name] imports ' . $name . ', outside the allowed namespaces'];
        }

        if (str_starts_with($name, self::FACADE_PREFIX)) {
            return ['[facade] imports ' . $name . ', a facade'];
        }

        foreach (self::REFUSED_PREFIXES as $refused) {
            if (str_starts_with($name, $refused)) {
                return ['[refused] imports ' . $name . ', refused in the domain'];
            }
        }

        $short = substr($name, (int) strrpos($name, '\\') + 1);
        if (\in_array($short, self::REFUSED_SHORT_NAMES, true)) {
            return ['[refused] imports ' . $name . ', refused in the domain'];
        }

        if (preg_match('/^Symfony\\\Component\\\DependencyInjection\\\Container\w*$/', $name) === 1) {
            return ['[refused] imports ' . $name . ', a container class refused in the domain'];
        }

        return self::checkFacade($name);
    }

    /**
     * @return list<string>
     */
    private static function checkFacade(string $name): array
    {
        if ((class_exists($name) || interface_exists($name)) && is_subclass_of($name, FacadeInterface::class)) {
            return ['[facade] uses ' . $name . ', which implements FacadeInterface'];
        }

        return [];
    }

    /**
     * @param list<PhpToken> $tokens
     *
     * @return list<string>
     */
    private static function checkConstruct(array $tokens, int $i): array
    {
        $token = $tokens[$i];
        $previous = $tokens[$i - 1] ?? null;
        $next = $tokens[$i + 1] ?? null;

        if ($token->is(T_GLOBAL)) {
            return ['[construct] uses `global`'];
        }

        if ($token->is(T_VARIABLE) && \in_array($token->text, self::SUPERGLOBALS, true)) {
            return ['[construct] reads the superglobal ' . $token->text];
        }

        if ($token->is([T_REQUIRE, T_REQUIRE_ONCE, T_INCLUDE, T_INCLUDE_ONCE])) {
            return ['[construct] uses `' . strtolower($token->text) . '`'];
        }

        if ($token->is(T_EVAL)) {
            return ['[construct] uses `eval`'];
        }

        if ($token->is(T_EXIT)) {
            return ['[construct] uses `' . strtolower($token->text) . '`'];
        }

        if ($token->text === '`') {
            return ['[construct] uses the backtick operator'];
        }

        if ($token->is(T_NEW) && $next !== null && ($next->is(T_VARIABLE) || $next->text === '(')) {
            return ['[construct] uses `new` on a variable'];
        }

        if ($token->is(T_VARIABLE) && $next !== null && $next->text === '(' && ($previous === null || !$previous->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON]))) {
            return ['[construct] calls the variable function ' . $token->text . '()'];
        }

        if ($token->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON]) && $next !== null && ($next->is(T_VARIABLE) || $next->text === '{')) {
            $after = $tokens[$i + 2] ?? null;
            if ($next->text === '{' || ($after !== null && $after->text === '(') || $token->is(T_DOUBLE_COLON)) {
                return ['[construct] uses a variable static or method name'];
            }
        }

        if ($token->is(T_STATIC) && ($previous === null || !$previous->is([T_NEW, T_INSTANCEOF])) && ($previous === null || $previous->text !== ':')) {
            for ($j = $i + 1; isset($tokens[$j]); ++$j) {
                if ($tokens[$j]->is(T_VARIABLE)) {
                    return ['[construct] declares a static property or function-static variable'];
                }
                if (!$tokens[$j]->is([...self::TYPE_TOKENS, T_PUBLIC, T_PROTECTED, T_PRIVATE, T_READONLY]) && !\in_array($tokens[$j]->text, ['?', '|', '&', '(', ')'], true)) {
                    break;
                }
            }
        }

        return [];
    }

    /**
     * @param list<PhpToken> $tokens
     * @param list<string>   $checkerNames
     *
     * @return list<string>
     */
    private static function checkCall(array $tokens, int $i, string $namespace, array $checkerNames): array
    {
        $token = $tokens[$i];
        $previous = $tokens[$i - 1] ?? null;
        $next = $tokens[$i + 1] ?? null;

        if (!$token->is([T_STRING, T_NAME_FULLY_QUALIFIED, T_NAME_QUALIFIED]) || $next === null || $next->text !== '(') {
            return [];
        }

        $name = strtolower(ltrim($token->text, '\\'));

        if ($previous !== null && $previous->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON])) {
            if (\in_array($name, self::REFUSED_METHODS, true)) {
                return ['[call] calls the refused method ' . $token->text . '()'];
            }

            if ($name === 'isgranted' && !self::receiverIsChecker($tokens, $i - 1, $checkerNames)) {
                return ['[call] calls isGranted() on a receiver not typed CapabilityCheckerInterface'];
            }

            return [];
        }

        if ($previous !== null && $previous->is([T_FUNCTION, T_NEW, T_CONST]) || $previous !== null && $previous->text === '#[') {
            return [];
        }

        if ($name === 'getservice') {
            return ['[call] calls getService()'];
        }

        if (\in_array($name, self::STREAM_FUNCTIONS, true)) {
            $argument = $tokens[$i + 2] ?? null;
            if ($argument !== null && $argument->is(T_CONSTANT_ENCAPSED_STRING)) {
                $literal = substr($argument->text, 1, -1);
                foreach (self::STREAM_SCHEMES as $scheme) {
                    if (str_starts_with(strtolower($literal), $scheme)) {
                        return ['[call] calls ' . $name . '() on the literal ' . $literal];
                    }
                }
            }
        }

        if ($token->is(T_STRING) && $namespace !== '' && \function_exists($namespace . '\\' . $name)) {
            return [];
        }

        if (str_contains($name, '\\')) {
            $declared = $token->is(T_NAME_QUALIFIED) ? $namespace . '\\' . $token->text : ltrim($token->text, '\\');

            return array_filter(self::ALLOWED, static fn (string $prefix): bool => str_starts_with($declared, $prefix)) !== [] && \function_exists($declared)
                ? []
                : ['[call] calls the function ' . $declared . '(), not declared by an allowed package'];
        }

        if (!\function_exists($name) || !(new ReflectionFunction($name))->isInternal()) {
            return ['[call] calls the function ' . $name . '(), neither internal to PHP nor declared by an allowed package'];
        }

        if (\in_array($name, self::REFUSED_FUNCTIONS, true) || array_filter(self::REFUSED_FUNCTION_PREFIXES, static fn (string $prefix): bool => str_starts_with($name, $prefix)) !== []) {
            return ['[call] calls the refused function ' . $name . '()'];
        }

        return [];
    }

    /**
     * @param list<PhpToken> $tokens
     *
     * @return list<string>
     */
    private static function checkConstant(array $tokens, int $i): array
    {
        $token = $tokens[$i];
        $previous = $tokens[$i - 1] ?? null;
        $next = $tokens[$i + 1] ?? null;

        if (!$token->is([T_STRING, T_NAME_FULLY_QUALIFIED]) || preg_match('/^\\\?[A-Z][A-Z0-9_]*$/', $token->text) !== 1) {
            return [];
        }

        if ($previous !== null && $previous->is(self::NOT_A_CONSTANT_BEFORE)) {
            return [];
        }

        // A typed class constant: `const array NAME = ...`.
        if ($next !== null && $next->text === '=' && isset($tokens[$i - 2]) && $tokens[$i - 2]->is(T_CONST)) {
            return [];
        }

        if ($next !== null && ($next->text === '(' || $next->is([T_DOUBLE_COLON, T_VARIABLE, T_NS_SEPARATOR]) || ($next->text === ':' && $previous !== null && \in_array($previous->text, ['(', ','], true)))) {
            return [];
        }

        $name = ltrim($token->text, '\\');
        $internal = array_merge(...array_values(array_diff_key(get_defined_constants(true), ['user' => true])));

        if (\array_key_exists($name, $internal)) {
            return [];
        }

        return ['[constant] names the constant ' . $name . ', which PHP itself does not define'];
    }

    /**
     * @param list<PhpToken> $tokens
     *
     * @return list<string>
     */
    private static function checkString(array $tokens, int $i): array
    {
        $token = $tokens[$i];

        if (!$token->is(T_CONSTANT_ENCAPSED_STRING)) {
            return [];
        }

        $value = stripcslashes(substr($token->text, 1, -1));
        $previous = $tokens[$i - 1] ?? null;
        $next = $tokens[$i + 1] ?? null;

        if ($value === 'capabilities' && (($previous !== null && $previous->text === '[' && $next !== null && $next->text === ']') || ($next !== null && $next->is(T_DOUBLE_ARROW)))) {
            return ['[string] uses `capabilities` as an array key or offset'];
        }

        $refused = [
            ...self::REFUSED_FUNCTIONS, ...self::REFUSED_SHORT_NAMES, ...self::HOST_CONSTANTS,
            'getService', 'get_string', 'require_login', 'has_capability', 'require_capability', 'add_action', 'add_filter',
        ];

        if (\in_array($value, $refused, true)) {
            return ["[string] holds the refused name '" . $value . "'"];
        }

        foreach ([...self::REFUSED_STRING_PREFIXES, ...self::REFUSED_PREFIXES, self::FACADE_PREFIX] as $prefix) {
            if (str_starts_with($value, $prefix)) {
                return ["[string] holds '" . $value . "', which starts with a refused prefix"];
            }
        }

        return [];
    }

    /**
     * The names of the properties and parameters declared with the type
     * `CapabilityCheckerInterface`.
     *
     * @param list<PhpToken> $tokens
     *
     * @return list<string>
     */
    private static function capabilityCheckerNames(array $tokens): array
    {
        $names = [];

        foreach ($tokens as $i => $token) {
            if ($token->is([T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED]) && str_ends_with($token->text, 'CapabilityCheckerInterface') && isset($tokens[$i + 1]) && $tokens[$i + 1]->is(T_VARIABLE)) {
                $names[] = substr($tokens[$i + 1]->text, 1);
            }
        }

        return $names;
    }

    /**
     * @param list<PhpToken> $tokens
     * @param list<string>   $checkerNames
     */
    private static function receiverIsChecker(array $tokens, int $operator, array $checkerNames): bool
    {
        $receiver = $tokens[$operator - 1] ?? null;

        if ($receiver === null) {
            return false;
        }

        if ($receiver->is(T_VARIABLE)) {
            return \in_array(substr($receiver->text, 1), $checkerNames, true);
        }

        $arrow = $tokens[$operator - 2] ?? null;
        $this_ = $tokens[$operator - 3] ?? null;

        return $receiver->is(T_STRING) && $arrow !== null && $arrow->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR]) && $this_ !== null && $this_->text === '$this' && \in_array($receiver->text, $checkerNames, true);
    }

    /**
     * @param array<string, string> $uses
     */
    private static function resolve(string $name, string $namespace, array $uses): string
    {
        $first = strtolower(explode('\\', $name)[0]);

        if (isset($uses[$first])) {
            return $uses[$first] . substr($name, \strlen($first));
        }

        if (\in_array(strtolower($name), ['self', 'static', 'parent'], true)) {
            return '';
        }

        return ltrim($namespace . '\\' . $name, '\\');
    }

    /**
     * The brace depth before a token: a `use` at depth 0 imports a name, inside a
     * class it uses a trait.
     *
     * @param list<PhpToken> $tokens
     */
    private static function depth(array $tokens, int $index): int
    {
        $depth = 0;

        for ($i = 0; $i < $index; ++$i) {
            if ($tokens[$i]->text === '{' || $tokens[$i]->is([T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES])) {
                ++$depth;
            } elseif ($tokens[$i]->text === '}') {
                --$depth;
            }
        }

        return $depth;
    }
}
