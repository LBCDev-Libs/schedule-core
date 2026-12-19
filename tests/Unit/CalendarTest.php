<?php

declare(strict_types=1);

namespace LBCDev\ScheduleCore\Tests;

use DateTimeImmutable;
use LBCDev\ScheduleCore\Exceptions\InvalidScheduleException;
use LBCDev\ScheduleCore\Schedule;
use LBCDev\ScheduleCore\ValueObjects\DaySchedule;
use LBCDev\ScheduleCore\ValueObjects\Period;
use LBCDev\ScheduleCore\ValueObjects\ScheduleException;
use LBCDev\ScheduleCore\ValueObjects\WeeklySchedule;
use PHPUnit\Framework\TestCase;

final class CalendarTest extends TestCase
{
    public function test_christmas_and_same_start_index(): void
    {
        $holiday = new ScheduleException('2026-12-24', DaySchedule::closed(), 'Navidad', '2026-12-31');
        $opening = new ScheduleException('2026-12-26', DaySchedule::custom(['10:00-12:00']));
        $first = new ScheduleException('2026-12-24', DaySchedule::allDay());
        $week = new WeeklySchedule(array_fill(1, 7, DaySchedule::allDay()));
        $schedule = new Schedule($week, [$first, $holiday, $opening]);
        self::assertSame(8, $holiday->spanDays());
        self::assertTrue($holiday->isRange());
        self::assertFalse($opening->isRange());
        self::assertTrue($holiday->covers('2026-12-24'));
        self::assertSame($first, $schedule->exceptions['2026-12-24']);
        self::assertSame($holiday, $schedule->exceptionFor('2026-12-31'));
        self::assertNull($schedule->exceptionFor('2027-01-01'));
        self::assertSame($opening, $schedule->exceptionFor(new DateTimeImmutable('2026-12-26 UTC')));
        $from = new DateTimeImmutable('2026-12-25 UTC');
        self::assertFalse($schedule->isOpenAt($from));
        self::assertSame('2026-12-26 10:00', $schedule->nextOpen($from)->format('Y-m-d H:i'));
        self::assertSame('2026-12-26 12:00', $schedule->nextClose($from)->format('Y-m-d H:i'));
        self::assertSame(366, (new ScheduleException('2024-01-01', DaySchedule::closed(), endDate: '2024-12-31'))->spanDays());
    }

    public function test_precedence_and_filter(): void
    {
        $closed = new WeeklySchedule;
        $open = new WeeklySchedule(array_fill(1, 7, DaySchedule::allDay()));
        $summer = Period::yearly('Verano', '06-15', '09-15', $open);
        $special = Period::between('Julio', '2026-07-01', '2026-07-31', $closed);
        $schedule = new Schedule($closed, [
            new ScheduleException('2026-07-12', DaySchedule::allDay(), 'Extra'),
            new ScheduleException('2026-07-11', DaySchedule::closed(), 'Cierre', '2026-07-13'),
            new ScheduleException('2026-07-10', DaySchedule::allDay(), 'Feria', '2026-07-20'),
        ], periods: [$summer, $special]);
        self::assertTrue((new Schedule($closed, periods: [$summer]))->hasSchedule());
        foreach ([
            '2026-06-14' => ['weekly', null, false],
            '2026-06-15' => ['period', 'Verano', true],
            '2026-07-01' => ['period', 'Julio', false],
            '2026-07-10' => ['exception', 'Feria', true],
            '2026-07-11' => ['exception', 'Cierre', false],
            '2026-07-12' => ['exception', 'Extra', true],
            '2026-07-13' => ['exception', 'Cierre', false],
            '2026-07-20' => ['exception', 'Feria', true],
            '2026-07-31' => ['period', 'Julio', false],
            '2026-09-15' => ['period', 'Verano', true],
            '2026-09-16' => ['weekly', null, false],
        ] as $date => [$source, $name, $isOpen]) {
            $result = $schedule->resolveDate($date);
            self::assertSame($source, $result['source'], $date);
            self::assertSame($name, $result['name'], $date);
            self::assertSame($isOpen, $result['schedule']->isOpenAt(720), $date);
            self::assertSame($isOpen, $schedule->isOpenAt(new DateTimeImmutable($date.' 12:00 UTC')), $date);
        }
        $from = new DateTimeImmutable('2026-06-01 UTC');
        self::assertSame('2026-06-15 00:00', $schedule->nextOpen($from)->format('Y-m-d H:i'));
    }

    public function test_year_wrap_and_leap_day(): void
    {
        $week = new WeeklySchedule;
        $winter = Period::yearly('Winter', '12-15', '01-15', $week);
        self::assertTrue($winter->covers('2026-12-15'));
        self::assertTrue($winter->covers('2027-01-15'));
        self::assertFalse($winter->covers('2027-01-16'));
        $leap = Period::yearly('Leap', '02-29', '02-29', $week);
        self::assertTrue($leap->covers('2028-02-29'));
        self::assertFalse($leap->covers('2027-02-28'));
        self::assertFalse($leap->covers('2027-03-01'));
    }

    public function test_json_round_trip(): void
    {
        $day = DaySchedule::custom(['22:00-02:00']);
        $week = new WeeklySchedule([5 => $day]);
        foreach ([
            new ScheduleException('2026-12-24', $day, 'Navidad', '2026-12-31'),
            new ScheduleException('2026-12-25', DaySchedule::closed()),
            Period::yearly('Winter', '12-15', '01-15', $week),
            Period::between('Summer', '2026-06-15', '2026-09-15', $week),
        ] as $object) {
            $json = json_encode($object->toArray(), JSON_THROW_ON_ERROR);
            self::assertEquals($object, $object::fromArray(json_decode($json, true, flags: JSON_THROW_ON_ERROR)));
        }
    }

    public function test_calendar_errors(): void
    {
        $week = new WeeklySchedule;
        $day = DaySchedule::closed();
        $range = new ScheduleException('2026-12-24', $day, endDate: '2026-12-31');
        foreach ([
            ['invalid_date', fn (): ScheduleException => new ScheduleException('2026-02-01', $day, endDate: '2026-02-29')],
            ['invalid_date_range', fn (): ScheduleException => new ScheduleException('2026-02-01', $day, endDate: '2026-01-31')],
            ['invalid_date_range', fn (): ScheduleException => new ScheduleException('2024-01-01', $day, endDate: '2025-01-01')],
            ['duplicate_date', fn (): Schedule => new Schedule($week, [$range, $range])],
            ['overlapping_exceptions', fn (): Schedule => new Schedule($week, [
                $range, new ScheduleException('2026-12-31', $day, endDate: '2027-01-07'),
            ])],
            ['invalid_date', fn (): Period => Period::yearly('Bad', '02-30', '03-01', $week)],
            ['invalid_date_range', fn (): Period => Period::between('Bad', '2026-12-01', '2026-11-30', $week)],
            ['overlapping_periods', fn (): Schedule => new Schedule($week, periods: [
                Period::yearly('Winter', '12-15', '01-15', $week),
                Period::yearly('January', '01-01', '01-31', $week),
            ])],
            ['overlapping_periods', fn (): Schedule => new Schedule($week, periods: [
                Period::between('A', '2026-06-01', '2026-06-30', $week),
                Period::between('B', '2026-06-30', '2026-07-01', $week),
            ])],
        ] as [$code, $create]) {
            try {
                $create();
                self::fail('Expected '.$code);
            } catch (InvalidScheduleException $error) {
                self::assertSame($code, $error->getErrorCode());
            }
        }
    }
}
