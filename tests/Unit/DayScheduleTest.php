<?php

declare(strict_types=1);

namespace LBCDev\ScheduleCore\Tests;

use LBCDev\ScheduleCore\Enums\DayType;
use LBCDev\ScheduleCore\Exceptions\InvalidScheduleException;
use LBCDev\ScheduleCore\ValueObjects\DaySchedule;
use LBCDev\ScheduleCore\ValueObjects\TimeRange;
use PHPUnit\Framework\TestCase;

final class DayScheduleTest extends TestCase
{
    public function test_explicit_types(): void
    {
        $closed = DaySchedule::closed();
        self::assertSame(DayType::Closed, $closed->type);
        self::assertTrue($closed->isClosed());
        self::assertFalse($closed->isOpenAt(0));
        self::assertSame([], $closed->ranges());

        $all = DaySchedule::allDay();
        self::assertSame(DayType::AllDay, $all->type);
        self::assertFalse($all->isClosed());
        self::assertTrue($all->isOpenAt(0));
        self::assertTrue($all->isOpenAt(1439));
        self::assertFalse($all->isOpenAt(1440));
        self::assertSame(['type' => 'all_day', 'ranges' => []], $all->toArray());
    }

    public function test_custom_sorts_and_merges_only_on_request(): void
    {
        $day = DaySchedule::custom(['12:00-13:00', new TimeRange(540, 600), '11:00-12:00', '10:00-11:00', '15:00-16:00']);
        self::assertSame(DayType::Custom, $day->type);
        self::assertTrue($day->isOpenAt(600));
        self::assertFalse($day->isOpenAt(780));
        self::assertSame([['09:00', '13:00'], ['15:00', '16:00']], $day->merged()->toArray()['ranges']);
        self::assertCount(5, $day->ranges());
        self::assertSame('09:00', $day->ranges()[0]->start());
        self::assertEquals($day, DaySchedule::fromArray($day->toArray()));
    }

    public function test_overlap_reports_both_ranges(): void
    {
        try {
            DaySchedule::custom(['11:00-12:00', '09:00-14:00']);
            self::fail('Expected overlap.');
        } catch (InvalidScheduleException $error) {
            self::assertSame('overlap', $error->getErrorCode());
            self::assertSame(['09:00-14:00', '11:00-12:00'], $error->context['ranges']);
        }
    }

    public function test_empty_custom_is_invalid(): void
    {
        $this->expectException(InvalidScheduleException::class);
        DaySchedule::custom([]);
    }

    public function test_closed_cannot_have_ranges(): void
    {
        $this->expectException(InvalidScheduleException::class);
        DaySchedule::fromArray(['type' => 'closed', 'ranges' => [['09:00', '10:00']]]);
    }
}
