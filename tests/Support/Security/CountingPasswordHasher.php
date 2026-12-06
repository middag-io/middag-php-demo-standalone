<?php

declare(strict_types=1);

/**
 * middag-io/demo-standalone — standalone proof harness for the MIDDAG OSS stack.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Demo\Helpdesk\Tests\Support\Security;

use SensitiveParameter;
use Symfony\Component\DependencyInjection\Attribute\Exclude;
use Symfony\Component\PasswordHasher\PasswordHasherInterface;

/**
 * Test-only decorator of the composition's password hasher: counts verify()
 * calls and keeps the argument order of the last one.
 */
#[Exclude]
final class CountingPasswordHasher implements PasswordHasherInterface
{
    public static int $verifies = 0;

    /** @var null|array{string, string} hash, plain password */
    public static ?array $lastVerify = null;

    public function __construct(private readonly PasswordHasherInterface $inner) {}

    public static function reset(): void
    {
        self::$verifies = 0;
        self::$lastVerify = null;
    }

    public function hash(#[SensitiveParameter] string $plainPassword): string
    {
        return $this->inner->hash($plainPassword);
    }

    public function verify(string $hashedPassword, #[SensitiveParameter] string $plainPassword): bool
    {
        ++self::$verifies;
        self::$lastVerify = [$hashedPassword, $plainPassword];

        return $this->inner->verify($hashedPassword, $plainPassword);
    }

    public function needsRehash(string $hashedPassword): bool
    {
        return $this->inner->needsRehash($hashedPassword);
    }
}
