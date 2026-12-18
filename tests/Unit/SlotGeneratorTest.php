<?php

declare(strict_types=1);

namespace LBCDev\ScheduleCore\Tests;

use DateTimeImmutable;
use InvalidArgumentException;
use LBCDev\ScheduleCore\Schedule;
use LBCDev\ScheduleCore\Slots\Slot;
use LBCDev\ScheduleCore\Slots\SlotGenerator;
use LBCDev\ScheduleCore\ValueObjects\DaySchedule;
use LBCDev\ScheduleCore\ValueObjects\ScheduleException;
use LBCDev\ScheduleCore\ValueObjects\WeeklySchedule;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SlotGeneratorTest extends TestCase
{
    private const MONDAY = '2025-01-06';

    private function schedule(): Schedule
    {
        return new Schedule(new WeeklySchedule([
            1 => DaySchedule::custom(['09:00-14:00']),
            2 => DaySchedule::custom(['09:15-10:45', '12:00-14:00']),
            3 => DaySchedule::allDay(),
            4 => DaySchedule::custom(['09:00-09:30', '09:30-10:00']),
        ]), [new ScheduleException('2025-01-08', DaySchedule::closed())]);
    }

    /**
     * @param  list<Slot>  $slots
     * @return list<string>
     */
    private function starts(array $slots): array
    {
        return array_map(static fn (Slot $slot): string => $slot->start->format('H:i'), $slots);
    }

    public function test_duration_alignment_and_capacity(): void
    {
        $schedule = $this->schedule();
        $slots = (new SlotGenerator($schedule, 60, capacity: 4))->forDate(self::MONDAY);
        self::assertSame(['09:00', '10:00', '11:00', '12:00', '13:00'], $this->starts($slots));
        self::assertSame('14:00', $slots[4]->end->format('H:i'));
        self::assertSame(4, $slots[0]->capacity);
        $halfHours = (new SlotGenerator($schedule, 30))->forDate(self::MONDAY);
        self::assertCount(10, $halfHours);
        self::assertSame(1, $halfHours[0]->capacity);
        self::assertSame([], (new SlotGenerator($schedule, 301))->forDate(self::MONDAY));
    }

    public function test_each_range_is_independent(): void
    {
        $generator = new SlotGenerator($this->schedule(), 60);
        self::assertSame(['09:15', '12:00', '13:00'], $this->starts($generator->forDate('2025-01-07')));
        self::assertSame([], $generator->forDate('2025-01-09'));
        self::assertTrue($this->schedule()->isOpenAt(new DateTimeImmutable('2025-01-09 09:30 UTC')));
    }

    public function test_sliding_slots(): void
    {
        $slots = (new SlotGenerator($this->schedule(), 60, 30))->forDate(self::MONDAY);
        self::assertCount(9, $slots);
        self::assertSame('09:30', $slots[1]->start->format('H:i'));
        self::assertSame('14:00', $slots[8]->end->format('H:i'));
    }

    public function test_minimum_notice_preserves_grid_and_includes_exact_threshold(): void
    {
        $generator = new SlotGenerator($this->schedule(), 60, minimumNoticeMinutes: 45);
        $now = new DateTimeImmutable('2025-01-06 09:15 UTC');
        self::assertSame(['10:00', '11:00', '12:00', '13:00'], $this->starts($generator->forDate(self::MONDAY, $now)));
        self::assertSame(['11:00', '12:00', '13:00'], $this->starts($generator->forDate(self::MONDAY, $now->modify('+1 second'))));
    }

    public function test_buffer_between_slots(): void
    {
        $generator = new SlotGenerator($this->schedule(), 60, bufferMinutes: 20);
        self::assertSame(['09:00', '10:20', '11:40', '13:00'], $this->starts($generator->forDate(self::MONDAY)));
    }

    public function test_inclusive_range_with_closure(): void
    {
        $generator = new SlotGenerator($this->schedule(), 60);
        $days = $generator->forRange(self::MONDAY, '2025-01-08', new DateTimeImmutable('2025-01-01 UTC'));
        self::assertSame(['2025-01-06', '2025-01-07', '2025-01-08'], array_keys($days));
        self::assertCount(5, $days[self::MONDAY]);
        self::assertCount(3, $days['2025-01-07']);
        self::assertSame([], $days['2025-01-08']);
    }

    public function test_all_day_and_spring_clock_change(): void
    {
        $schedule = new Schedule(new WeeklySchedule([7 => DaySchedule::allDay()]), timezone: 'Europe/Madrid');
        $generator = new SlotGenerator($schedule, 60);
        $slots = $generator->forDate('2025-03-30');
        self::assertCount(23, $slots);
        self::assertNotContains('02:00', $this->starts($slots));
        self::assertSame('2025-03-31 00:00', $slots[22]->end->format('Y-m-d H:i'));
    }

    public function test_nonexistent_closing_time_cannot_extend_a_range(): void
    {
        $week = new WeeklySchedule([7 => DaySchedule::custom(['01:30-02:30'])]);
        $generator = new SlotGenerator(new Schedule($week, timezone: 'Europe/Madrid'), 60);
        self::assertSame([], $generator->forDate('2025-03-30'));
    }

    public function test_exception_can_add_slots_on_a_closed_day(): void
    {
        $schedule = new Schedule(new WeeklySchedule, [
            new ScheduleException('2025-01-11', DaySchedule::custom(['11:00-12:00'])),
        ]);
        $slots = (new SlotGenerator($schedule, 30))->forDate('2025-01-11');
        self::assertSame(['11:00', '11:30'], $this->starts($slots));
    }

    /** @return list<array{int, int, int, int, int}> */
    public static function invalidParameters(): array
    {
        return [
            [0, 60, 1, 0, 0],
            [60, 0, 1, 0, 0],
            [60, 60, 0, 0, 0],
            [60, 60, 1, -1, 0],
            [60, 60, 1, 0, -1],
        ];
    }

    #[DataProvider('invalidParameters')]
    public function test_invalid_parameters(int $duration, int $step, int $capacity, int $notice, int $buffer): void
    {
        $this->expectException(InvalidArgumentException::class);
        new SlotGenerator($this->schedule(), $duration, $step, $capacity, $notice, $buffer);
    }
}
