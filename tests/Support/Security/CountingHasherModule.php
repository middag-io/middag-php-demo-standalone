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

use Middag\Framework\Kernel\Module\AbstractModule;
use Symfony\Component\DependencyInjection\Attribute\Exclude;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\PasswordHasher\PasswordHasherInterface;

/**
 * Test-only module: decorates the composition's password hasher with
 * CountingPasswordHasher. Only the security defaults test lists it.
 */
#[Exclude]
final class CountingHasherModule extends AbstractModule
{
    protected const MODULE_IDNUMBER = 'test_counting_hasher';

    protected const REQUIRES = ['helpdesk_standalone'];

    public function build(ContainerBuilder $container): void
    {
        $container->register(CountingPasswordHasher::class, CountingPasswordHasher::class)
            ->setDecoratedService(PasswordHasherInterface::class)
            ->setArguments([new Reference(CountingPasswordHasher::class . '.inner')]);
    }
}
