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

namespace Middag\Demo\Helpdesk\Tests\Shells\WordPress;

use Middag\Demo\Helpdesk\Shell\WordPress\Kernel;
use Middag\Demo\Helpdesk\Shell\WordPress\Security\RoleInstaller;
use Middag\Framework\Http\Contract\CapabilityDefinitionInterface;
use Middag\WordPress\Security\Enum\WooCommerceCapability;
use Middag\WordPress\Security\Enum\WpCapability;
use Middag\WordPress\Security\WpCapabilityMap;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The parser part of the WordPress capability map (DEMO-002, rule 8 and
 * "Default grants"), on plain PHPUnit: Kernel::CAPABILITIES is a bijection
 * between the definitions of domain/Security and the capabilities RoleInstaller
 * writes at activation, every value is the plugin's own, none is a core or
 * WooCommerce capability, the adapter's WpCapabilityMap accepts the pair, the
 * roles hold the default grants, and a key the map does not know maps to
 * nothing, so the checker denies it.
 *
 * @internal
 */
#[CoversNothing]
final class CapabilityMapTest extends TestCase
{
    /** The default grants of DEMO-002, as RoleInstaller writes them. */
    private const array DEFAULT_GRANTS = [
        'administrator' => ['middag_helpdesk_access', 'middag_helpdesk_supervise'],
        RoleInstaller::AGENT_ROLE => ['middag_helpdesk_access'],
    ];

    #[Test]
    public function theMapIsABijectionBetweenTheDefinitionsAndTheCapabilitiesWrittenAtActivation(): void
    {
        $keys = array_keys(Kernel::CAPABILITIES);
        $values = array_values(Kernel::CAPABILITIES);
        $declared = RoleInstaller::registrar()->declared();
        sort($keys);
        sort($values);
        sort($declared);

        self::assertSame($this->definitionKeys(), $keys, 'every definition is mapped, and only those');
        self::assertSame($declared, $values, 'every mapped capability is granted at activation, and only those');
        self::assertSame(\count($values), \count(array_unique($values)), 'no two keys share a capability');

        // The adapter's map refuses anything but a bijection onto the plugin's own list.
        self::assertSame(Kernel::CAPABILITIES, (new WpCapabilityMap(Kernel::CAPABILITIES, RoleInstaller::registrar()->declared()))->all());
    }

    #[Test]
    public function everyValueIsThePluginsOwnCapability(): void
    {
        foreach (Kernel::CAPABILITIES as $key => $capability) {
            self::assertStringStartsWith(Kernel::TABLE_PREFIX, $capability, $key);
            self::assertNull(WpCapability::tryFrom($capability), $key . ' is not a WordPress core capability');
            self::assertNull(WooCommerceCapability::tryFrom($capability), $key . ' is not a WooCommerce capability');
        }
    }

    #[Test]
    public function theRolesHoldTheDefaultGrants(): void
    {
        $grants = (new ReflectionClass(RoleInstaller::registrar()))->getProperty('capabilitiesByRole')->getValue(RoleInstaller::registrar());

        self::assertSame(self::DEFAULT_GRANTS, $grants);
    }

    #[Test]
    public function anUnmappedKeyMapsToNothing(): void
    {
        $map = new WpCapabilityMap(Kernel::CAPABILITIES, RoleInstaller::registrar()->declared());

        self::assertNull($map->capabilityFor('helpdesk:unknown'));
        self::assertSame('middag_helpdesk_access', $map->capabilityFor('helpdesk:access'));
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
}
