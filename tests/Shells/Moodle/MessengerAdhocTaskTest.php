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

use core\task\manager;
use local_middaghelpdesk\task\messenger_adhoc_task;
use LogicException;
use Middag\Demo\Helpdesk\Shell\Moodle\Bootstrap;
use Middag\Demo\Helpdesk\Shell\Moodle\Kernel;
use Middag\Demo\Helpdesk\Tests\Shells\Moodle\Support\ConformanceAdhocTask;
use Middag\Demo\Helpdesk\Tests\Shells\Moodle\Support\ConformanceKernel;
use Middag\Demo\Helpdesk\Tests\Shells\Moodle\Support\FailableAdhocService;
use Middag\Demo\Helpdesk\Tests\Shells\Moodle\Support\FailableFailureTransport;
use Middag\Framework\Bus\Command\CommandSerializer;
use Middag\Framework\Bus\Conformance\HostTaskFailureSemanticsConformanceTestCase;
use Middag\Framework\Bus\DependencyInjection\MessengerDefinitions;
use Middag\Moodle\Bus\MoodleAdhocTransport;
use PHPUnit\Framework\Attributes\CoversNothing;
use Psr\Container\ContainerInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Event\WorkerRunningEvent;
use Symfony\Component\Messenger\Retry\RetryStrategyInterface;

/**
 * The help desk's adhoc task keeps the failure semantics of FW-008 (DEMO-002,
 * "Moodle host callbacks"): the framework's host task kit runs against the
 * adapter's task base over the help desk's own composition, in a real Moodle
 * with its adhoc table. The retry sends to the help desk's async transport,
 * so a retried message is a new row of its messenger_adhoc_task; the failure
 * table is replaced by an in-memory transport the kit can read.
 *
 * Runs in Moodle's PHPUnit 10 or later (the kit's tests are attributes), so
 * from Moodle 5.x on; never in the root suite (phpunit.xml excludes it).
 *
 * @internal
 */
#[CoversNothing]
final class MessengerAdhocTaskTest extends HostTaskFailureSemanticsConformanceTestCase
{
    private int $originalId = 0;

    private bool $settled = false;

    private string $errorLog = '';

    private false|string $previousErrorLog = false;

    protected function setUp(): void
    {
        parent::setUp();

        ConformanceKernel::resetAll();
        ConformanceKernel::$failBoot = false;
        ConformanceKernel::$container = null;
        FailableAdhocService::$refuse = false;
        FailableFailureTransport::$failSends = false;
        $this->deleteRows();

        $this->errorLog = (string) tempnam(sys_get_temp_dir(), 'helpdesk-kit-');
        $this->previousErrorLog = ini_set('error_log', $this->errorLog);
    }

    protected function tearDown(): void
    {
        ini_set('error_log', $this->previousErrorLog === false ? '' : $this->previousErrorLog);
        @unlink($this->errorLog);
        FailableAdhocService::$refuse = false;
        FailableFailureTransport::$failSends = false;
        ConformanceKernel::$failBoot = false;
        ConformanceKernel::resetAll();
        $this->deleteRows();
    }

    protected function runTask(Envelope $envelope): void
    {
        $task = $this->queued($envelope);

        $dispatcher = $this->container()->get(MessengerDefinitions::EVENT_DISPATCHER);
        \assert($dispatcher instanceof EventDispatcherInterface);
        // The Worker acks or rejects the original inside handleMessage(), before this event.
        $dispatcher->addListener(WorkerRunningEvent::class, function (WorkerRunningEvent $event): void {
            $this->settled = $this->settled || !$event->isWorkerIdle();
        });

        $task->execute();
    }

    protected function runTaskWithFailingBoot(Envelope $envelope): void
    {
        ConformanceKernel::$failBoot = true;

        $task = new ConformanceAdhocTask();
        $task->set_custom_data((new CommandSerializer())->encode($envelope) + [MoodleAdhocTransport::TRANSPORT_KEY => Bootstrap::QUEUE]);
        $task->set_id(99);
        $task->execute();
    }

    protected function hostQueue(): array
    {
        global $DB;

        $serializer = new CommandSerializer();
        $queued = [];

        foreach ($DB->get_records('task_adhoc', ['classname' => '\\' . messenger_adhoc_task::class], 'id') as $row) {
            $data = json_decode((string) $row->customdata, true);
            \assert(\is_array($data));
            $queued[] = $serializer->decode(['body' => $data['body'], 'headers' => $data['headers']]);
        }

        return $queued;
    }

    protected function failureTransport(): FailableFailureTransport
    {
        if (ConformanceKernel::$failBoot) {
            // The boot failed: no failure transport was ever built to send to.
            return new FailableFailureTransport();
        }

        $transport = $this->container()->get('conformance.failure_transport');
        \assert($transport instanceof FailableFailureTransport);

        return $transport;
    }

    protected function retryStrategy(): RetryStrategyInterface
    {
        $locator = $this->container()->get(MessengerDefinitions::RETRY_STRATEGY_LOCATOR);
        \assert($locator instanceof ContainerInterface);
        $strategy = $locator->get(Bootstrap::QUEUE);
        \assert($strategy instanceof RetryStrategyInterface);

        return $strategy;
    }

    protected function failQueueWrites(): void
    {
        FailableAdhocService::$refuse = true;
        FailableFailureTransport::$failSends = true;
    }

    protected function originalWasSettled(): bool
    {
        return $this->settled;
    }

    protected function criticalLog(): array
    {
        $lines = explode("\n", (string) file_get_contents($this->errorLog));

        return array_values(array_filter($lines, static fn (string $line): bool => str_contains($line, '[middag.critical]')));
    }

    /**
     * The original row: queued in the adhoc table under the test kernel's task
     * class, read back as cron reads it.
     */
    private function queued(Envelope $envelope): ConformanceAdhocTask
    {
        global $DB;

        $task = new ConformanceAdhocTask();
        // Under the help desk's component, as its own tasks are: Moodle cannot
        // tell the component of a class outside the plugin's namespace.
        $task->set_component(Kernel::COMPONENT);
        $task->set_custom_data((new CommandSerializer())->encode($envelope) + [MoodleAdhocTransport::TRANSPORT_KEY => Bootstrap::QUEUE]);

        $this->originalId = (int) manager::queue_adhoc_task($task);

        $loaded = manager::adhoc_task_from_record($DB->get_record('task_adhoc', ['id' => $this->originalId], '*', MUST_EXIST));
        \assert($loaded instanceof ConformanceAdhocTask);

        // Boot now, so the listener sees the container the task will use.
        ConformanceKernel::init();

        return $loaded;
    }

    private function container(): ContainerInterface
    {
        ConformanceKernel::init();

        return ConformanceKernel::$container ?? throw new LogicException('The conformance kernel did not boot.');
    }

    private function deleteRows(): void
    {
        global $DB;

        $DB->delete_records_select('task_adhoc', 'classname IN (?, ?)', [
            '\\' . ConformanceAdhocTask::class,
            '\\' . messenger_adhoc_task::class,
        ]);
    }
}
