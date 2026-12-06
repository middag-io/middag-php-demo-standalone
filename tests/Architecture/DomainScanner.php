<?php

declare(strict_types=1);

/**
 * middag-io/demo-standalone — standalone proof harness for the MIDDAG OSS stack.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Demo\Helpdesk\Tests\Architecture;

use Middag\Framework\Database\PdoConnectionAdapter;
use Middag\Framework\Http\Auth\SessionAuthenticator;
use Middag\Framework\Http\Auth\SessionCapabilityChecker;
use Middag\Framework\Http\EventListener\RouteAccessListener;
use Middag\Framework\Http\Security\AccessGate;
use Middag\Framework\Http\Security\SymfonyCsrfTokenVerifier;
use PhpToken;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Reads PHP source with the tokenizer and reports what DEMO-001 refuses in
 * `domain/`: names outside the allowed namespaces (Moodle, WordPress, their
 * adapters, a shell), refused framework and Symfony namespaces, host functions,
 * `global`, superglobals, host constants and facades.
 */
final class DomainScanner
{
    /** Name prefixes a domain file may use. */
    private const array ALLOWED = ['Middag\Framework\\', 'Middag\Ui\\', 'Symfony\Component\\', 'Symfony\Contracts\\', 'Psr\\', 'Middag\Demo\Helpdesk\\'];

    /** Prefixes refused even inside the allowed names. */
    private const array REFUSED = [
        'Middag\Demo\Helpdesk\Shell\\',
        'Middag\Framework\Runtime\\',
        'Middag\Framework\Kernel\Facade\\',
        AccessGate::class,
        SessionAuthenticator::class,
        SessionCapabilityChecker::class,
        SymfonyCsrfTokenVerifier::class,
        PdoConnectionAdapter::class,
        RouteAccessListener::class,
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

    /** Host functions named by DEMO-001 and DEMO-002, refused in the domain. */
    private const array HOST_FUNCTIONS = [
        'get_string', 'require_login', 'has_capability', 'require_capability', 'get_config', 'set_config', 'add_action', 'add_filter',
        'do_action', 'apply_filters', 'current_user_can', 'get_option', 'update_option', 'is_user_logged_in', 'get_current_user_id',
        'getenv', 'putenv', 'header', 'setcookie', 'mail', 'exec', 'shell_exec', 'system', 'passthru', 'proc_open', 'popen', 'unserialize',
        'password_hash', 'password_verify', 'crypt', 'call_user_func', 'call_user_func_array', 'constant', 'ini_set', 'spl_autoload_register',
    ];

    /** Function prefixes of the hosts. */
    private const array HOST_FUNCTION_PREFIXES = ['wp_', 'session_', 'curl_', 'socket_'];

    private const array SUPERGLOBALS = ['$GLOBALS', '$_SESSION', '$_GET', '$_POST', '$_COOKIE', '$_SERVER', '$_FILES', '$_ENV', '$_REQUEST'];

    private const array HOST_CONSTANTS = ['ABSPATH', 'WPINC', 'WP_DEBUG', 'WP_CONTENT_DIR', 'MOODLE_INTERNAL', 'CLI_SCRIPT'];

    /**
     * @return list<string> the problems of every PHP file under the directory
     */
    public static function scanDirectory(string $directory): array
    {
        $problems = [];
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS));

        foreach ($files as $file) {
            if ($file instanceof SplFileInfo && $file->getExtension() === 'php') {
                foreach (self::scanFile($file->getPathname()) as $problem) {
                    $problems[] = $file->getPathname() . ': ' . $problem;
                }
            }
        }

        sort($problems);

        return $problems;
    }

    /**
     * @return list<string>
     */
    public static function scanFile(string $path): array
    {
        $tokens = array_values(array_filter(
            PhpToken::tokenize((string) file_get_contents($path)),
            static fn (PhpToken $token): bool => !$token->is([T_WHITESPACE, T_COMMENT, T_DOC_COMMENT]),
        ));
        $problems = [];
        $namespace = '';
        $uses = [];

        foreach ($tokens as $i => $token) {
            if ($token->is(T_NAMESPACE) && isset($tokens[$i + 1]) && $tokens[$i + 1]->is([T_NAME_QUALIFIED, T_STRING])) {
                $namespace = $tokens[$i + 1]->text;
            }

            if ($token->is(T_USE) && isset($tokens[$i + 1]) && $tokens[$i + 1]->is([T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_STRING]) && self::depth($tokens, $i) === 0) {
                $name = ltrim($tokens[$i + 1]->text, '\\');
                $uses[strtolower(substr($name, (int) strrpos('\\' . $name, '\\')))] = $name;
                $problems = [...$problems, ...self::checkName($name)];
            }

            if ($token->is(T_NAME_FULLY_QUALIFIED)) {
                $problems = [...$problems, ...self::checkName(ltrim($token->text, '\\'))];
            }

            if ($token->is(T_GLOBAL)) {
                $problems[] = 'uses `global`';
            }

            if ($token->is(T_VARIABLE) && \in_array($token->text, self::SUPERGLOBALS, true)) {
                $problems[] = 'reads the superglobal ' . $token->text;
            }

            if ($token->is(T_STRING) && \in_array($token->text, self::HOST_CONSTANTS, true)) {
                $problems[] = 'names the host constant ' . $token->text;
            }

            if ($token->is([T_STRING, T_NAME_FULLY_QUALIFIED]) && isset($tokens[$i + 1]) && $tokens[$i + 1]->text === '(') {
                $previous = $tokens[$i - 1] ?? null;

                if ($previous !== null && $previous->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW])) {
                    continue;
                }

                $function = strtolower(ltrim($token->text, '\\'));

                if (\in_array($function, self::HOST_FUNCTIONS, true) || array_filter(self::HOST_FUNCTION_PREFIXES, static fn (string $prefix): bool => str_starts_with($function, $prefix)) !== []) {
                    $problems[] = 'calls the host function ' . $function . '()';
                }
            }
        }

        unset($namespace, $uses);

        return array_values(array_unique($problems));
    }

    /**
     * @return list<string>
     */
    private static function checkName(string $name): array
    {
        $allowed = array_filter(self::ALLOWED, static fn (string $prefix): bool => str_starts_with($name, $prefix)) !== [];

        if (!$allowed && str_contains($name, '\\')) {
            return ['imports ' . $name . ', outside the allowed namespaces'];
        }

        foreach (self::REFUSED as $refused) {
            if (str_starts_with($name, $refused)) {
                return ['imports ' . $name . ', refused in the domain'];
            }
        }

        return [];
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
