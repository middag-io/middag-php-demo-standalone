<?php

declare(strict_types=1);

/**
 * middag-io/demo-standalone — standalone proof harness for the MIDDAG OSS stack.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Demo\Helpdesk\Tests\Support\Container;

use Middag\Framework\Kernel\Module\AbstractModule;
use ReflectionClass;
use ReflectionMethod;
use Symfony\Component\DependencyInjection\Attribute\Exclude;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\Compiler\ServiceLocatorTagPass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Test-only module: publishes a locator of the private services as
 * `test.private_services`, the way FrameworkBundle's test container does, so
 * a test reads a private service without the application making it public.
 * Only the test suite lists it, after the shell module.
 */
#[Exclude]
final class TestServicesModule extends AbstractModule implements CompilerPassInterface
{
    public const string LOCATOR = 'test.private_services';

    protected const MODULE_IDNUMBER = 'test_services';

    protected const REQUIRES = ['helpdesk_standalone'];

    public function build(ContainerBuilder $container): void
    {
        $container->addCompilerPass(new self(), PassConfig::TYPE_BEFORE_OPTIMIZATION, 11);
    }

    public function process(ContainerBuilder $container): void
    {
        $references = [];

        foreach ($container->getDefinitions() as $id => $definition) {
            if (!$definition->isPublic() && !$definition->isAbstract() && !$definition->isSynthetic() && !str_starts_with($id, '.') && $this->isBuildable($definition)) {
                $references[$id] = new Reference($id, ContainerBuilder::IGNORE_ON_INVALID_REFERENCE);
            }
        }

        foreach ($container->getAliases() as $id => $alias) {
            if (!$alias->isPublic() && !str_starts_with($id, '.')) {
                $references[$id] = new Reference((string) $alias, ContainerBuilder::IGNORE_ON_INVALID_REFERENCE);
            }
        }

        $container->setAlias(self::LOCATOR, (string) ServiceLocatorTagPass::register($container, $references))->setPublic(true);
    }

    /**
     * A module pass runs before optimization (FW-022), when discovery still
     * holds the classes that the removing passes drop as unused. A reference
     * from the locator keeps a definition alive, so a discovered class that no
     * container can build (a value object with a named constructor, for
     * instance) stays out of the locator.
     */
    private function isBuildable(Definition $definition): bool
    {
        if (null !== $definition->getFactory()) {
            return true;
        }

        $class = $definition->getClass();

        if (null === $class || !class_exists($class)) {
            return true;
        }

        $reflection = new ReflectionClass($class);
        $constructor = $reflection->getConstructor();

        return $reflection->isInstantiable() && (!$constructor instanceof ReflectionMethod || $constructor->isPublic());
    }
}
