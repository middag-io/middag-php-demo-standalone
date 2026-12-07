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

namespace Middag\Demo\Helpdesk\Tests\Shells\Moodle\Support;

use Closure;
use Middag\Demo\Helpdesk\Persistence\Model\HelpdeskModel;
use Middag\Demo\Helpdesk\Shell\Moodle\Bootstrap;
use Middag\Demo\Helpdesk\Shell\Moodle\Facade\HelpdeskFacade;
use Middag\Demo\Helpdesk\Shell\Moodle\Kernel;
use Middag\Framework\Bus\Conformance\ConformanceCommandHandler;
use Middag\Framework\Bus\DependencyInjection\MessengerAutoconfiguration;
use Middag\Framework\Bus\DependencyInjection\MessengerDefinitions;
use Middag\Moodle\Bus\MoodleFailureTransport;
use Middag\Moodle\Domain\Task\Contract\AdhocServiceInterface;
use Middag\Moodle\Http\Contract\RouterInterface;
use Middag\Moodle\Runtime\Kernel as MoodleKernel;
use RuntimeException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Routing\RouteCollection;

/**
 * A kernel over the help desk's own composition (Bootstrap::definitions()),
 * compiled fresh and never dumped, for the host task conformance kit. It
 * takes the help desk's facade and Model slots, so it never boots in a
 * process where the help desk's own kernel runs. On top
 * of the composition it adds only what the kit needs to see and to break:
 * the kit's handler, an in-memory failure transport in place of the failure
 * table (it takes the place of the composition's, without calling it), an adhoc service whose writes can be refused, and public ids for the
 * retry strategy and the event dispatcher. The bus stack, the retry and
 * failure listeners and the async transport are the help desk's.
 */
final class ConformanceKernel extends MoodleKernel
{
    /** Set to make the next boot throw. */
    public static bool $failBoot = false;

    /** The compiled container of the last boot. */
    public static ?ContainerBuilder $container = null;

    protected static function componentName(): string
    {
        return Kernel::COMPONENT;
    }

    protected static function facadeBase(): string
    {
        return HelpdeskFacade::class;
    }

    protected static function modelBase(): string
    {
        return HelpdeskModel::class;
    }

    protected static function builder(): Closure
    {
        return static function (RouterInterface $router): ContainerBuilder {
            if (self::$failBoot) {
                throw new RuntimeException('the container cannot be built');
            }

            global $CFG;

            $builder = Bootstrap::definitions($CFG->dirroot . '/local/middaghelpdesk');
            $builder->register(ConformanceCommandHandler::class, ConformanceCommandHandler::class)
                ->addTag(MessengerAutoconfiguration::HANDLER_TAG);
            // Declared as a decorator so the composition's own failure
            // transport definition (the DSN the adapter's boot check reads)
            // stays; it replaces that transport and never calls it.
            $builder->register('conformance.failure_transport', FailableFailureTransport::class)
                ->setDecoratedService('messenger.transport.' . MoodleFailureTransport::NAME)
                ->setPublic(true);
            $builder->register('conformance.adhoc_service', FailableAdhocService::class)
                ->setDecoratedService(AdhocServiceInterface::class)
                ->setArguments([new Reference('conformance.adhoc_service.inner')]);
            $builder->findDefinition(MessengerDefinitions::RETRY_STRATEGY_LOCATOR)->setPublic(true);
            $builder->findDefinition(MessengerDefinitions::EVENT_DISPATCHER)->setPublic(true);
            $builder->compile();

            $builder->set(RouterInterface::class, $router);
            $builder->set(RouteCollection::class, new RouteCollection());

            return self::$container = $builder;
        };
    }
}
