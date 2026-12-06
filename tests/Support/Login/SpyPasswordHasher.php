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

namespace Middag\Demo\Helpdesk\Tests\Support\Login;

use Closure;
use SensitiveParameter;
use Symfony\Component\DependencyInjection\Attribute\Exclude;
use Symfony\Component\PasswordHasher\Hasher\NativePasswordHasher;
use Symfony\Component\PasswordHasher\PasswordHasherInterface;

/**
 * Test-only password hasher: delegates to the native hasher and records each
 * call in order, so a test proves which calls the login made.
 */
#[Exclude]
final class SpyPasswordHasher implements PasswordHasherInterface
{
    /** @var list<array{0: string, 1: list<string>}> */
    public array $calls = [];

    /** @var null|Closure(): void runs inside each verify(), before the native check */
    public ?Closure $onVerify = null;

    private readonly NativePasswordHasher $inner;

    public function __construct()
    {
        $this->inner = new NativePasswordHasher();
    }

    public function hash(#[SensitiveParameter] string $plainPassword): string
    {
        $this->calls[] = ['hash', [$plainPassword]];

        return $this->inner->hash($plainPassword);
    }

    public function verify(string $hashedPassword, #[SensitiveParameter] string $plainPassword): bool
    {
        $this->calls[] = ['verify', [$hashedPassword, $plainPassword]];
        if ($this->onVerify instanceof Closure) {
            ($this->onVerify)();
        }

        return $this->inner->verify($hashedPassword, $plainPassword);
    }

    public function needsRehash(string $hashedPassword): bool
    {
        $this->calls[] = ['needsRehash', [$hashedPassword]];

        return $this->inner->needsRehash($hashedPassword);
    }

    /**
     * The names of the recorded calls, in order.
     *
     * @return list<string>
     */
    public function names(): array
    {
        return array_column($this->calls, 0);
    }

    public function reset(): void
    {
        $this->calls = [];
    }
}
