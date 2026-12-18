<?php

declare(strict_types=1);

namespace LBCDev\ScheduleCore\Tests;

use DateTimeImmutable;
use DateTimeZone;
use LBCDev\ScheduleCore\Exceptions\InvalidScheduleException;
use LBCDev\ScheduleCore\Schedule;
use LBCDev\ScheduleCore\ValueObjects\DaySchedule;
use LBCDev\ScheduleCore\ValueObjects\ScheduleException;
use LBCDev\ScheduleCore\ValueObjects\WeeklySchedule;
use PHPUnit\Framework\TestCase;

final class ScheduleTest extends TestCase
{
    private function schedule(): Schedule
    {
        return new Schedule(new WeeklySchedule([
            1 => DaySchedule::custom(['09:00-14:00', '16:00-18:00']),
            2 => DaySchedule::allDay(),
        ]), [
            new ScheduleException('2025-01-13', DaySchedule::closed(), 'Holiday'),
            new ScheduleException('2025-01-11', DaySchedule::custom(['10:00-12:00'])),
        ]);
    }

    public function test_boundaries_and_spatie_agree(): void
    {
        $schedule = $this->schedule();
        $spatie = $schedule->toSpatie();
        foreach ([
            '2025-01-06 08:59:59' => false,
            '2025-01-06 09:00:00' => true,
            '2025-01-06 13:59:59' => true,
            '2025-01-06 14:00:00' => false,
            '2025-01-06 15:59:59' => false,
            '2025-01-06 16:00:00' => true,
            '2025-01-06 18:00:00' => false,
            '2025-01-07 00:00:00' => true,
            '2025-01-07 23:59:59' => true,
            '2025-01-08 00:00:00' => false,
            '2025-01-11 10:00:00' => true,
            '2025-01-11 12:00:00' => false,
            '2025-01-13 10:00:00' => false,
        ] as $time => $expected) {
            $moment = new DateTimeImmutable($time.' UTC');
            self::assertSame($expected, $schedule->isOpenAt($moment), $time);
            self::assertSame($expected, $spatie->isOpenAt($moment), $time);
        }

        self::assertTrue($schedule->hoursForDate('2025-01-13')->isClosed());
        self::assertSame('Holiday', $schedule->exceptions['2025-01-13']->reason);
        self::assertSame('10:00-12:00', $schedule->hoursForDate('2025-01-11')->ranges()[0]->toString());
    }

    public function test_local_date_and_independent_adapter(): void
    {
        $schedule = new Schedule(new WeeklySchedule, [
            new ScheduleException('2025-07-07', DaySchedule::custom(['00:00-01:00'])),
        ], 'Europe/Madrid');
        $moment = new DateTimeImmutable('2025-07-06 22:00 UTC');
        self::assertTrue($schedule->hoursForDate($moment)->isOpenAt(0));
        self::assertTrue($schedule->toSpatie()->isOpenAt($moment));
        $schedule->toSpatie()->setTimezone(new DateTimeZone('UTC'));
        self::assertTrue($schedule->isOpenAt($moment));
        self::assertFalse($schedule->isOpenAt($moment->modify('+1 hour')));
    }

    public function test_has_schedule_requires_an_opening(): void
    {
        self::assertTrue($this->schedule()->hasSchedule());
        self::assertFalse((new Schedule(new WeeklySchedule))->hasSchedule());
        self::assertFalse((new Schedule(new WeeklySchedule, [
            new ScheduleException('2025-01-01', DaySchedule::closed()),
        ]))->hasSchedule());
        self::assertTrue((new Schedule(new WeeklySchedule, [
            new ScheduleException('2025-01-01', DaySchedule::allDay()),
        ]))->hasSchedule());
    }

    public function test_next_transitions(): void
    {
        $schedule = $this->schedule();
        $from = new DateTimeImmutable('2025-01-06 10:30 UTC');
        self::assertSame('2025-01-06 14:00', $schedule->nextClose($from)->format('Y-m-d H:i'));
        self::assertSame('2025-01-06 16:00', $schedule->nextOpen($from)->format('Y-m-d H:i'));
        self::assertSame('2025-01-11 10:00', $schedule->nextOpen(new DateTimeImmutable('2025-01-10 UTC'))->format('Y-m-d H:i'));
    }

    public function test_invalid_calendar_date(): void
    {
        $this->expectException(InvalidScheduleException::class);
        new ScheduleException('2025-02-29', DaySchedule::closed());
    }

    public function test_duplicate_dates_are_rejected(): void
    {
        $exception = new ScheduleException('2025-01-01', DaySchedule::closed());
        $this->expectException(InvalidScheduleException::class);
        new Schedule(new WeeklySchedule, [$exception, $exception]);
    }
}
