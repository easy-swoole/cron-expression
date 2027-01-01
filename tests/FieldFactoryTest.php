<?php

declare(strict_types=1);

namespace EasySwoole\CronExpression\Tests;

use EasySwoole\CronExpression\FieldFactory;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * @author Michael Dowling <mtdowling@gmail.com>
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\EasySwoole\CronExpression\FieldFactory::class)]
class FieldFactoryTest extends TestCase
{
    public function testRetrievesFieldInstances(): void
    {
        $mappings = [
            0 => 'EasySwoole\CronExpression\MinutesField',
            1 => 'EasySwoole\CronExpression\HoursField',
            2 => 'EasySwoole\CronExpression\DayOfMonthField',
            3 => 'EasySwoole\CronExpression\MonthField',
            4 => 'EasySwoole\CronExpression\DayOfWeekField',
        ];

        $f = new FieldFactory();

        foreach ($mappings as $position => $class) {
            $this->assertInstanceOf($class, $f->getField($position));
        }
    }

    public function testValidatesFieldPosition(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $f = new FieldFactory();
        $f->getField(-1);
    }
}
