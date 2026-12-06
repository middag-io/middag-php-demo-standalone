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

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Every manifest resolves from the public registry only (DEMO-001, "Loading the
 * domain without a copy"): no `repositories` key, `minimum-stability: stable`,
 * no `dev-` constraint and no stability flag; no lock entry installs from a path,
 * a local or `file://` URL or a `dev-` version; every lock is in sync with its
 * manifest; every package of a shell lock has the version of the root lock.
 *
 * @internal
 */
#[CoversNothing]
final class ComposerNoLocalRepositoryTest extends TestCase
{
    #[Test]
    public function noManifestHasALocalRepositoryOrAnUnstableConstraint(): void
    {
        $problems = [];

        foreach ($this->manifests() as $path) {
            $problems = [...$problems, ...$this->manifestProblems($path, $this->json($path))];
        }

        self::assertSame([], $problems);
    }

    #[Test]
    public function noLockInstallsFromALocalSource(): void
    {
        $problems = [];

        foreach ($this->manifests() as $path) {
            $problems = [...$problems, ...$this->lockProblems($this->json($this->lockOf($path)), $this->lockOf($path))];
        }

        self::assertSame([], $problems);
    }

    #[Test]
    public function everyLockIsInSyncWithItsManifest(): void
    {
        foreach ($this->manifests() as $path) {
            self::assertFileExists($this->lockOf($path));
            self::assertSame($this->json($this->lockOf($path))['content-hash'] ?? null, self::contentHash($this->json($path)), $this->lockOf($path) . ' is stale');
        }
    }

    #[Test]
    public function shellLocksAgreeWithTheRootLock(): void
    {
        $root = $this->versions($this->committedRootLock());
        $problems = [];

        foreach ($this->manifests() as $path) {
            if ($path === $this->root() . '/composer.json') {
                continue;
            }

            foreach ($this->versions($this->json($this->lockOf($path))) as $name => $version) {
                if (($root[$name] ?? null) !== $version) {
                    $problems[] = $this->lockOf($path) . ': ' . $name . ' ' . $version . ', root ' . ($root[$name] ?? 'absent');
                }
            }
        }

        self::assertSame([], $problems);
    }

    #[Test]
    public function aViolatingManifestAndLockFail(): void
    {
        $manifest = ['repositories' => [['type' => 'path', 'url' => '../framework']], 'minimum-stability' => 'dev', 'require' => ['a/b' => 'dev-main', 'c/d' => '^1.0@beta']];
        $lock = ['packages' => [['name' => 'a/b', 'version' => 'dev-main', 'dist' => ['type' => 'path', 'url' => '../framework']], ['name' => 'e/f', 'version' => '1.0.0', 'source' => ['type' => 'git', 'url' => 'file:///tmp/f']]]];

        self::assertSame([
            'x.json has a repositories key',
            'x.json has minimum-stability dev',
            'x.json: a/b dev-main is a dev- constraint or carries a stability flag',
            'x.json: c/d ^1.0@beta is a dev- constraint or carries a stability flag',
        ], $this->manifestProblems('x.json', $manifest));
        self::assertSame([
            'x.lock: a/b has the dev- version dev-main',
            'x.lock: a/b installs from a path',
            'x.lock: a/b has the local URL ../framework',
            'x.lock: e/f has the local URL file:///tmp/f',
        ], $this->lockProblems($lock, 'x.lock'));
    }

    /**
     * Composer's content hash of a manifest: the relevant keys, sorted, as JSON.
     *
     * @param array<string, mixed> $manifest
     */
    public static function contentHash(array $manifest): string
    {
        $relevant = array_intersect_key($manifest, array_flip(['name', 'version', 'require', 'require-dev', 'conflict', 'replace', 'provide', 'minimum-stability', 'prefer-stable', 'repositories', 'extra']));

        if (\is_array($manifest['config'] ?? null) && isset($manifest['config']['platform'])) {
            $relevant['config']['platform'] = $manifest['config']['platform'];
        }

        ksort($relevant);

        return md5((string) json_encode($relevant));
    }

    /**
     * @param array<string, mixed> $manifest
     *
     * @return list<string>
     */
    private function manifestProblems(string $path, array $manifest): array
    {
        $problems = [];

        if (\array_key_exists('repositories', $manifest)) {
            $problems[] = $path . ' has a repositories key';
        }

        if (($manifest['minimum-stability'] ?? 'stable') !== 'stable') {
            $problems[] = $path . ' has minimum-stability ' . $manifest['minimum-stability'];
        }

        foreach (['require', 'require-dev'] as $section) {
            foreach ((array) ($manifest[$section] ?? []) as $name => $constraint) {
                if (preg_match('/(^|\s|\|)dev-|@(dev|alpha|beta|rc|stable)\b/i', (string) $constraint) === 1) {
                    $problems[] = $path . ': ' . $name . ' ' . $constraint . ' is a dev- constraint or carries a stability flag';
                }
            }
        }

        return $problems;
    }

    /**
     * @param array<string, mixed> $lock
     *
     * @return list<string>
     */
    private function lockProblems(array $lock, string $path): array
    {
        $problems = [];

        foreach ([...(array) ($lock['packages'] ?? []), ...(array) ($lock['packages-dev'] ?? [])] as $package) {
            $name = (string) ($package['name'] ?? '');
            $version = (string) ($package['version'] ?? '');

            if (str_starts_with($version, 'dev-') || str_ends_with($version, '-dev')) {
                $problems[] = $path . ': ' . $name . ' has the dev- version ' . $version;
            }

            if (($package['dist']['type'] ?? null) === 'path') {
                $problems[] = $path . ': ' . $name . ' installs from a path';
            }

            foreach (['dist', 'source'] as $kind) {
                $url = (string) ($package[$kind]['url'] ?? '');
                if ($url !== '' && preg_match('#^(file://|/|\.{1,2}/|[A-Za-z]:\\\)#', $url) === 1) {
                    $problems[] = $path . ': ' . $name . ' has the local URL ' . $url;
                }
            }
        }

        return array_values(array_unique($problems));
    }

    /**
     * @param array<string, mixed> $lock
     *
     * @return array<string, string>
     */
    private function versions(array $lock): array
    {
        $versions = [];

        foreach ([...(array) ($lock['packages'] ?? []), ...(array) ($lock['packages-dev'] ?? [])] as $package) {
            $versions[(string) $package['name']] = (string) $package['version'];
        }

        return $versions;
    }

    /**
     * @return list<string> the root manifest and every shell manifest
     */
    private function manifests(): array
    {
        return [$this->root() . '/composer.json', ...(glob($this->root() . '/shells/*/composer.json') ?: [])];
    }

    private function lockOf(string $manifest): string
    {
        return substr($manifest, 0, -4) . 'lock';
    }

    /**
     * The root lock as committed: the highest and lowest CI jobs resolve the
     * root manifest again, so the working copy of composer.lock is not the
     * one the shell lock is pinned to.
     *
     * @return array<string, mixed>
     */
    private function committedRootLock(): array
    {
        $output = [];
        $status = 1;
        exec('git -C ' . escapeshellarg($this->root()) . ' show HEAD:composer.lock 2>/dev/null', $output, $status);

        if (0 !== $status) {
            return $this->json($this->root() . '/composer.lock');
        }

        $data = json_decode(implode("\n", $output), true);
        self::assertIsArray($data, 'HEAD:composer.lock');

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    private function json(string $path): array
    {
        $data = json_decode((string) file_get_contents($path), true);
        self::assertIsArray($data, $path);

        return $data;
    }

    private function root(): string
    {
        return \dirname(__DIR__, 2);
    }
}
