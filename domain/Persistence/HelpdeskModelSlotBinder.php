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

namespace Middag\Demo\Helpdesk\Persistence;

use Middag\Demo\Helpdesk\Persistence\Model\HelpdeskModel;
use Middag\Demo\Helpdesk\Persistence\Model\Ticket;
use Middag\Framework\Database\Contract\ConnectionAdapterInterface;
use Psr\Container\ContainerInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Writes the HelpdeskModel slot in the standalone composition: the
 * connection, the cast resolver and the Model event dispatcher, then the
 * model event listeners that need that dispatcher. The shell
 * module calls bind() at boot, before anything reads a model.
 */
#[AutoconfigureTag('middag.host_entry')]
final readonly class HelpdeskModelSlotBinder
{
    public function __construct(
        private ConnectionAdapterInterface $connection,
        #[Autowire(service: 'service_container')]
        private ContainerInterface $casts,
        #[Autowire(service: 'event_dispatcher')]
        private EventDispatcherInterface $dispatcher,
    ) {}

    public function bind(): void
    {
        HelpdeskModel::setConnection($this->connection);
        HelpdeskModel::setCastResolver($this->casts);
        HelpdeskModel::setEventDispatcher($this->dispatcher);
        Ticket::guardLifecycle();
    }
}
