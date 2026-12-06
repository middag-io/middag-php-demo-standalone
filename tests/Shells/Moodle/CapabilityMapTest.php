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

namespace Middag\Demo\Helpdesk\Tests\Shells\Moodle;

use Middag\Demo\Helpdesk\Shell\Moodle\Kernel;
use Middag\Framework\Http\Auth\CapabilityRequirement;
use Middag\Framework\Http\Contract\CapabilityDefinitionInterface;
use Middag\Moodle\Security\MoodleCapabilityChecker;
use Middag\Moodle\Security\MoodleCapabilityMap;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The parser part of the Moodle capability map (DEMO-002, rule 8 and "Default
 * grants"), on plain PHPUnit: Kernel::CAPABILITIES is a bijection between the
 * definitions of domain/Security and the capabilities of db/access.php, every
 * value carries the plugin prefix and none is a core capability, the context
 * level, type, risk bits and archetypes are the default grants, and a key the
 * map does not know is denied by the adapter's checker before any Moodle call.
 *
 * @internal
 */
#[CoversNothing]
final class CapabilityMapTest extends TestCase
{
    /** Moodle's values of the constants db/access.php reads (lib/accesslib.php). */
    private const array MOODLE_CONSTANTS = [
        'MOODLE_INTERNAL' => true,
        'CONTEXT_SYSTEM' => 10,
        'CAP_ALLOW' => 1,
        'RISK_PERSONAL' => 0x0008,
        'RISK_SPAM' => 0x0010,
    ];

    /** The default grants of DEMO-002, as db/access.php writes them. */
    private const array DEFAULT_GRANTS = [
        'local/middaghelpdesk:access' => ['captype' => 'write', 'contextlevel' => 10, 'riskbitmask' => 0x0008 | 0x0010, 'archetypes' => ['manager' => 1]],
        'local/middaghelpdesk:supervise' => ['captype' => 'write', 'contextlevel' => 10, 'riskbitmask' => 0x0008, 'archetypes' => ['manager' => 1]],
    ];

    #[Test]
    public function theMapIsABijectionBetweenTheDefinitionsAndAccessPhp(): void
    {
        $keys = array_keys(Kernel::CAPABILITIES);
        $values = array_values(Kernel::CAPABILITIES);
        $definitions = $this->definitionKeys();
        $declared = array_keys($this->accessFile());
        sort($keys);
        sort($values);
        sort($declared);

        self::assertSame($definitions, $keys, 'every definition is mapped, and only those');
        self::assertSame($declared, $values, 'every mapped capability is declared in db/access.php, and only those');
        self::assertSame(\count($values), \count(array_unique($values)), 'no two keys share a capability');
    }

    #[Test]
    public function everyValueIsThePluginsOwnCapability(): void
    {
        foreach (Kernel::CAPABILITIES as $key => $capability) {
            self::assertStringStartsWith('local/middaghelpdesk:', $capability, $key);
            self::assertStringStartsNotWith('moodle/', $capability, $key . ' is not a core capability');
        }
    }

    #[Test]
    public function accessPhpHoldsTheDefaultGrants(): void
    {
        self::assertSame(self::DEFAULT_GRANTS, $this->accessFile());
    }

    #[Test]
    public function anUnmappedKeyIsDenied(): void
    {
        $checker = new MoodleCapabilityChecker(new MoodleCapabilityMap(Kernel::CAPABILITIES));

        self::assertFalse($checker->isGranted(CapabilityRequirement::from('helpdesk:unknown')));
    }

    /**
     * @return list<string>
     */
    private function definitionKeys(): array
    {
        $keys = [];

        foreach (glob(\dirname(__DIR__, 3) . '/domain/Security/*.php') ?: [] as $path) {
            $class = 'Middag\Demo\Helpdesk\Security\\' . basename($path, '.php');
            $reflection = new ReflectionClass($class);
            if ($reflection->implementsInterface(CapabilityDefinitionInterface::class)) {
                $definition = $reflection->newInstance();
                \assert($definition instanceof CapabilityDefinitionInterface);
                $keys[] = $definition->capabilityReference()->key;
            }
        }

        sort($keys);

        return $keys;
    }

    /**
     * The `$capabilities` of db/access.php, read in a separate PHP process with
     * Moodle's constants, so the test process defines no Moodle constant.
     *
     * @return array<string, mixed>
     */
    private function accessFile(): array
    {
        $script = '';
        foreach (self::MOODLE_CONSTANTS as $name => $value) {
            $script .= 'define(' . var_export($name, true) . ', ' . var_export($value, true) . ');';
        }
        $script .= 'require ' . var_export(\dirname(__DIR__, 3) . '/shells/moodle/db/access.php', true) . ';';
        $script .= 'echo json_encode($capabilities, JSON_THROW_ON_ERROR);';

        $output = [];
        $status = 1;
        exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($script), $output, $status);
        self::assertSame(0, $status, implode("\n", $output));

        $capabilities = json_decode(implode("\n", $output), true);
        self::assertIsArray($capabilities);

        return $capabilities;
    }
}
