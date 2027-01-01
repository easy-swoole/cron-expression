<?php

declare(strict_types=1);

namespace EasySwoole\CronExpression\Tests;

use DateTimeImmutable;
use EasySwoole\CronExpression\CronExpression;
use EasySwoole\CronExpression\DayOfWeekField;
use EasySwoole\CronExpression\MinutesField;
use EasySwoole\CronExpression\MonthField;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RegressionTest extends TestCase
{
    public static function invalidExpressions(): iterable
    {
        foreach (['*/-5', '*/0', '*/+5', '*/5/2', '1e1', '1.0', '10-3', '5,,7', '*/1e1', '1-5/-3', '*/9999999999999999999999'] as $minute) {
            yield [$minute . ' * * * *'];
        }
        foreach (['MON#1#extra', "MON#1#\xff", 'MON#1.2', 'MON#1e0', 'MON##', 'MON#0', 'MON#6', 'MONLL', 'MON-FRI/0', 'MON,?'] as $weekday) {
            yield ['0 0 * * ' . $weekday];
        }
        yield ['0 0 5WW * *'];
        yield ['0 0 1-5W * *'];
        yield ['0 0 0W * *'];
    }

    #[DataProvider('invalidExpressions')]
    public function testInvalidRuleCannotReplaceValidRule(string $expression): void
    {
        self::assertFalse(CronExpression::isValidExpression($expression));
        $cron = new CronExpression('5 * * * *');
        try {
            $cron->setExpression($expression);
            self::fail('Invalid expression accepted');
        } catch (InvalidArgumentException) {
            self::assertSame('5 * * * *', $cron->getExpression());
        }
    }

    public function testNamedRangeExpansionUsesTheSameBoundsAsMatching(): void
    {
        $days = new DayOfWeekField();
        self::assertSame([0, 2, 4, 6, 7], $days->getRangeForExpression('SUN-THU/2,SAT-SUN', 7));
        self::assertSame([1, 3, 5], $days->getRangeForExpression('mon-fri/2', 7));
        self::assertSame([1, 3], (new MonthField())->getRangeForExpression('JAN-MAR/2', 12));
        self::assertTrue((new CronExpression('0 0 * * 00#1'))->isDue(new DateTimeImmutable('2027-01-03 00:00 UTC')));
    }

    public function testInvalidStepRejectedBeforeRangeExpansion(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new MinutesField())->getRangeForExpression('*/-5', 59);
    }

    public function testSetPartRejectsTwoQuestionMarks(): void
    {
        $cron = new CronExpression('0 0 ? * MON');
        $this->expectException(InvalidArgumentException::class);
        $cron->setPart(CronExpression::WEEKDAY, '?');
    }

    public static function schedules(): iterable
    {
        yield ['*/15,5 * * * *', 120];
        yield ['*/59 * * * *', 48];
        yield ['0 23,1 * * *', 2];
        yield ['5,1-10/3,5 * * * *', 120];
        yield ['0 */23 * * *', 2];
    }

    #[DataProvider('schedules')]
    public function testForwardAndBackwardSearchMatchEveryDueMinute(string $rule, int $count): void
    {
        $cron = new CronExpression($rule);
        $start = new DateTimeImmutable('2027-01-01 00:00 UTC');
        $end = $start->modify('+1 day');
        $due = [];
        for ($time = $start; $time < $end; $time = $time->modify('+1 minute')) {
            if ($cron->isDue($time)) {
                $due[] = $time->getTimestamp();
            }
        }
        self::assertCount($count, $due);
        $forward = $cron->getMultipleRunDates($count, $start, false, true);
        $backward = $cron->getMultipleRunDates($count, $end, true);
        self::assertSame($due, array_map(static fn ($t) => $t->getTimestamp(), $forward));
        self::assertSame(array_reverse($due), array_map(static fn ($t) => $t->getTimestamp(), $backward));
    }

    public function testNearestWeekdayDoesNotSpillIntoAnotherMonth(): void
    {
        $start = new DateTimeImmutable('2027-02-01 00:00 UTC');
        self::assertSame('2027-03-31', (new CronExpression('0 0 31W * *'))->getNextRunDate($start)->format('Y-m-d'));
        self::assertSame('2027-02-26', (new CronExpression('0 0 LW * *'))->getNextRunDate($start)->format('Y-m-d'));
    }

    public function testUpstreamDayAndWeekdayUnionIsPreserved(): void
    {
        $cron = new CronExpression('0 0 */2 * MON');
        self::assertTrue($cron->isDue(new DateTimeImmutable('2027-01-03 00:00 UTC')));
        self::assertTrue($cron->isDue(new DateTimeImmutable('2027-01-04 00:00 UTC')));
        self::assertFalse($cron->isDue(new DateTimeImmutable('2027-01-06 00:00 UTC')));
        self::assertCount(2, $cron->getMultipleRunDates(2, null));
    }
}
