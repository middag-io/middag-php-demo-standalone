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

namespace Middag\Demo\Helpdesk\Tests\Domain;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use Middag\Framework\Bus\Attribute\RecurringCommand;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Throwable;

/**
 * Each domain recurring command has an expression or a frequency that a Moodle
 * scheduled task row and an Action Scheduler recurring action can both
 * represent (DEMO-001, `domain/Schedule/`): a cron expression of five fields,
 * each `*`, `*` with a step, a number, a range or a list of those; or a
 * frequency of whole minutes that divides an hour, whole hours that divide a
 * day, one day or one week.
 *
 * @internal
 */
#[CoversNothing]
final class RecurringCommandExpressionTest extends TestCase
{
    #[Test]
    public function everyDomainRecurringCommandIsRepresentableOnBothHosts(): void
    {
        $declarations = $this->declarations();

        self::assertNotSame([], $declarations);

        foreach ($declarations as $class => $attribute) {
            self::assertTrue($this->representable($attribute), $class . ' has an expression or frequency both hosts represent');
        }
    }

    #[Test]
    #[DataProvider('expressions')]
    public function theRuleAcceptsAndRefusesTheStatedForms(?string $cron, int|string|null $every, bool $expected): void
    {
        self::assertSame($expected, $this->representable(new RecurringCommand(cron: $cron, every: $every)));
    }

    /**
     * @return iterable<string, array{?string, null|int|string, bool}>
     */
    public static function expressions(): iterable
    {
        yield 'every five minutes' => ['*/5 * * * *', null, true];

        yield 'lists and ranges' => ['0,30 8-18 * * 1-5', null, true];

        yield 'named day' => ['0 0 * * MON', null, false];

        yield 'last day of month' => ['0 0 L * *', null, false];

        yield 'six fields' => ['0 */5 * * * *', null, false];

        yield 'macro' => ['@daily', null, false];

        yield 'one hour' => [null, '1 hour', true];

        yield 'one day' => [null, 'P1D', true];

        yield 'fifteen minutes in seconds' => [null, 900, true];

        yield 'seven minutes' => [null, '7 minutes', false];

        yield 'ninety seconds' => [null, 90, false];

        yield 'five hours' => [null, '5 hours', false];
    }

    /**
     * @return array<class-string, RecurringCommand>
     */
    private function declarations(): array
    {
        $declarations = [];

        foreach (glob(\dirname(__DIR__, 2) . '/domain/Schedule/*.php') ?: [] as $path) {
            $class = 'Middag\Demo\Helpdesk\Schedule\\' . basename($path, '.php');
            foreach ((new ReflectionClass($class))->getAttributes(RecurringCommand::class) as $attribute) {
                $declarations[$class] = $attribute->newInstance();
            }
        }

        return $declarations;
    }

    private function representable(RecurringCommand $command): bool
    {
        if ($command->cron !== null) {
            $fields = preg_split('/\s+/', trim($command->cron)) ?: [];

            return \count($fields) === 5 && array_filter($fields, static fn (string $field): bool => preg_match('/^(\*(\/\d+)?|\d+(-\d+)?)(,(\*(\/\d+)?|\d+(-\d+)?))*$/', $field) !== 1) === [];
        }

        $seconds = $this->seconds($command->every);

        if ($seconds === null || $seconds <= 0 || $seconds % 60 !== 0) {
            return false;
        }

        $minutes = intdiv($seconds, 60);

        return ($minutes < 60 && 60 % $minutes === 0)
            || ($minutes % 60 === 0 && $minutes <= 1440 && 24 % intdiv($minutes, 60) === 0)
            || $minutes === 1440 * 7;
    }

    private function seconds(int|string|null $every): ?int
    {
        if (\is_int($every) || (\is_string($every) && ctype_digit($every))) {
            return (int) $every;
        }

        if (!\is_string($every)) {
            return null;
        }

        $start = new DateTimeImmutable('2026-01-05 00:00:00', new DateTimeZone('UTC'));

        try {
            $end = str_starts_with($every, 'P') ? $start->add(new DateInterval($every)) : $start->modify('+' . $every);
        } catch (Throwable) {
            return null;
        }

        return $end instanceof DateTimeImmutable ? $end->getTimestamp() - $start->getTimestamp() : null;
    }
}
