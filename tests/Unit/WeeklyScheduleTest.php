<?php

declare(strict_types=1);

namespace LBCDev\ScheduleCore\Tests;

use LBCDev\ScheduleCore\Exceptions\InvalidScheduleException;
use LBCDev\ScheduleCore\ValueObjects\DaySchedule;
use LBCDev\ScheduleCore\ValueObjects\WeeklySchedule;
use PHPUnit\Framework\TestCase;

final class WeeklyScheduleTest extends TestCase
{
    public function test_empty_week(): void
    {
        $week = new WeeklySchedule([3 => DaySchedule::closed()]);
        self::assertTrue($week->isEmpty());
        self::assertNull($week->openingRange());
        self::assertSame('Sin horario', $week->summary());
        self::assertSame('No schedule', $week->summary('en'));
        self::assertSame(range(1, 7), array_keys($week->toArray()));
    }

    public function test_json_round_trip_and_bounds(): void
    {
        $week = WeeklySchedule::fromArray([
            6 => ['type' => 'custom', 'ranges' => [['15:15', '18:01']]],
            1 => ['type' => 'custom', 'ranges' => [['08:45', '12:00']]],
        ]);
        self::assertSame([8, 19], $week->openingRange());
        self::assertFalse($week->isEmpty());
        $data = $week->toArray();
        self::assertSame(['type' => 'closed', 'ranges' => []], $data[2]);
        $data[7] = ['type' => 'all_day', 'ranges' => []];
        $copy = WeeklySchedule::fromArray(json_decode(json_encode($data, JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR));
        self::assertSame($data, $copy->toArray());
        self::assertSame([0, 24], $copy->openingRange());
    }

    public function test_copy_and_grouping(): void
    {
        $source = new WeeklySchedule([
            1 => DaySchedule::custom(['09:00-14:00']),
            6 => DaySchedule::custom(['10:00-13:00']),
        ]);
        $week = $source->copyDay(1, [2, 3, 4, 5]);
        self::assertTrue($source->day(2)->isClosed());
        self::assertSame([9, 14], $week->openingRange());
        self::assertSame('L–V 09:00–14:00; S 10:00–13:00', $week->summary());
        self::assertSame('Mon–Fri 09:00–14:00; Sat 10:00–13:00', $week->summary('en'));
        self::assertSame('L 09:00–14:00; X 09:00–14:00; S 10:00–13:00', $source->copyDay(1, [3])->summary());
    }

    public function test_invalid_iso_day(): void
    {
        try {
            WeeklySchedule::fromArray([0 => ['type' => 'closed']]);
            self::fail('Expected invalid weekday.');
        } catch (InvalidScheduleException $error) {
            self::assertSame('invalid_day', $error->getErrorCode());
        }
    }

    public function test_invalid_copy_target(): void
    {
        $this->expectException(InvalidScheduleException::class);
        (new WeeklySchedule)->copyDay(1, [8]);
    }
}
