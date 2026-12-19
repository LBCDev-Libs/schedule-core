<?php

declare(strict_types=1);

namespace LBCDev\ScheduleCore\Tests;

use DateTimeImmutable;
use LBCDev\ScheduleCore\Exceptions\InvalidScheduleException;
use LBCDev\ScheduleCore\Schedule;
use LBCDev\ScheduleCore\Slots\Slot;
use LBCDev\ScheduleCore\Slots\SlotGenerator;
use LBCDev\ScheduleCore\ValueObjects\DaySchedule;
use LBCDev\ScheduleCore\ValueObjects\ScheduleException;
use LBCDev\ScheduleCore\ValueObjects\TimeRange;
use LBCDev\ScheduleCore\ValueObjects\WeeklySchedule;
use PHPUnit\Framework\TestCase;

final class OvernightTest extends TestCase
{
    public function test_owner_minutes_and_summary(): void
    {
        $range = TimeRange::fromStrings('22:00', '02:00');
        self::assertSame([1320, 1560, 240], [$range->startMinute, $range->endMinute, $range->durationMinutes()]);
        self::assertTrue($range->crossesMidnight());
        self::assertSame(120, $range->tailMinutes());
        self::assertSame('22:00-02:00', $range->toString());
        $midnight = TimeRange::fromStrings('22:00', '00:00');
        self::assertSame('22:00-24:00', $midnight->toString());
        self::assertFalse($midnight->crossesMidnight());
        self::assertSame(0, $midnight->tailMinutes());

        $week = new WeeklySchedule([5 => DaySchedule::custom([$range])]);
        self::assertSame('V 22:00–02:00', $week->summary());
        self::assertSame([22, 26], $week->openingRange());
        self::assertEquals($week, WeeklySchedule::fromArray($week->toArray()));

        $this->expectException(InvalidScheduleException::class);
        new TimeRange(1320, 2761);
    }

    public function test_overlap_including_sunday_wrap(): void
    {
        foreach ([1, 7] as $iso) {
            try {
                new WeeklySchedule([
                    $iso => DaySchedule::custom(['22:00-02:00']),
                    $iso % 7 + 1 => DaySchedule::custom(['01:00-03:00']),
                ]);
                self::fail('Expected overlap.');
            } catch (InvalidScheduleException $error) {
                self::assertSame('overlap', $error->getErrorCode());
            }
        }
    }

    public function test_closed_saturday_keeps_friday_tail_and_slots(): void
    {
        $night = DaySchedule::custom(['22:00-02:00']);
        $schedule = new Schedule(new WeeklySchedule([5 => $night, 6 => $night]), [
            new ScheduleException('2026-07-04', DaySchedule::closed()),
        ], 'Europe/Madrid');
        $friday = new DateTimeImmutable('2026-07-03 23:00 Europe/Madrid');
        $saturday = $friday->modify('+2 hours');
        self::assertTrue($schedule->isOpenAt($saturday));
        self::assertTrue($schedule->toSpatie()->isOpenAt($saturday));
        self::assertFalse($schedule->isOpenAt($saturday->modify('+1 hour')));
        self::assertFalse($schedule->isOpenAt($saturday->modify('+1 day')));
        foreach ([$friday, $saturday] as $from) {
            self::assertSame('2026-07-04 02:00', $schedule->nextClose($from)->format('Y-m-d H:i'));
        }
        self::assertSame('2026-07-10 22:00', $schedule->nextOpen($friday)->format('Y-m-d H:i'));

        $days = (new SlotGenerator($schedule, 60))->forRange('2026-07-03', '2026-07-04', $friday);
        self::assertSame([], $days['2026-07-04']);
        $slots = $days['2026-07-03'];
        self::assertCount(4, $slots);
        self::assertSame('2026-07-04 00:00 Europe/Madrid', $slots[2]->start->format('Y-m-d H:i e'));
        self::assertSame('2026-07-04 02:00', $slots[3]->end->format('Y-m-d H:i'));
        $crossing = (new SlotGenerator($schedule, 180))->forDate('2026-07-03');
        self::assertSame('2026-07-04 01:00', $crossing[0]->end->format('Y-m-d H:i'));
    }

    public function test_spring_clock_change_in_tail(): void
    {
        $week = new WeeklySchedule([6 => DaySchedule::custom(['23:00-04:00'])]);
        $generator = new SlotGenerator(new Schedule($week, timezone: 'Europe/Madrid'), 60);
        $slots = $generator->forDate('2025-03-29');
        self::assertSame(['23:00', '00:00', '01:00', '03:00'], array_map(
            static fn (Slot $slot): string => $slot->start->format('H:i'),
            $slots,
        ));
    }
}
