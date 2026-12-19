<?php

declare(strict_types=1);

namespace LBCDev\ScheduleCore\Slots;

use DateInterval;
use DateTimeImmutable;
use DateTimeInterface;
use InvalidArgumentException;
use LBCDev\ScheduleCore\Schedule;

final readonly class SlotGenerator
{
    private int $stepMinutes;

    public function __construct(
        private Schedule $schedule,
        private int $durationMinutes,
        ?int $stepMinutes = null,
        private int $capacity = 1,
        private int $minimumNoticeMinutes = 0,
        private int $bufferMinutes = 0,
    ) {
        $this->stepMinutes = $stepMinutes ?? $durationMinutes;
        if ($durationMinutes < 1 || $this->stepMinutes < 1 || $capacity < 1) {
            throw new InvalidArgumentException('Duration, step and capacity must be positive.');
        }
        if ($minimumNoticeMinutes < 0 || $bufferMinutes < 0) {
            throw new InvalidArgumentException('Minimum notice and buffer cannot be negative.');
        }
    }

    /** @return list<Slot> */
    public function forDate(DateTimeInterface|string $date, ?DateTimeInterface $now = null): array
    {
        $day = $this->schedule->localDate($date);
        $earliest = null;
        if ($this->minimumNoticeMinutes > 0) {
            $reference = $now ? DateTimeImmutable::createFromInterface($now) : new DateTimeImmutable;
            $earliest = $reference->add(new DateInterval('PT'.$this->minimumNoticeMinutes.'M'));
        }

        $slots = [];
        $stride = $this->bufferMinutes > 0
            ? max($this->stepMinutes, $this->durationMinutes + $this->bufferMinutes)
            : $this->stepMinutes;

        foreach ($this->schedule->hoursForDate($day)->ranges() as $range) {
            $latest = $range->endMinute - $this->durationMinutes;
            for ($minute = $range->startMinute; $minute <= $latest; $minute += $stride) {
                $start = $day->setTime(intdiv($minute, 60), $minute % 60);
                if ($earliest !== null && $start < $earliest) {
                    continue;
                }

                $finish = $minute + $this->durationMinutes;
                $end = $day->setTime(intdiv($finish, 60), $finish % 60);

                // Reject nonexistent local starts and intervals distorted by a clock change.
                $lastSecond = $end->setTimestamp($end->getTimestamp() - 1);
                if (self::minuteOfDay($start) !== $minute % 1440
                    || self::minuteOfDay($lastSecond) !== ($finish - 1) % 1440
                    || $end->getTimestamp() - $start->getTimestamp() !== $this->durationMinutes * 60) {
                    continue;
                }

                $slots[] = new Slot($start, $end, $this->capacity);
                if ($this->bufferMinutes > 0) {
                    $earliest = $end->add(new DateInterval('PT'.$this->bufferMinutes.'M'));
                }
            }
        }

        return $slots;
    }

    private static function minuteOfDay(DateTimeImmutable $time): int
    {
        return (int) $time->format('G') * 60 + (int) $time->format('i');
    }

    /** @return array<string, list<Slot>> */
    public function forRange(DateTimeInterface|string $from, DateTimeInterface|string $to, ?DateTimeInterface $now = null): array
    {
        $first = $this->schedule->localDate($from);
        $last = $this->schedule->localDate($to);
        if ($first > $last) {
            throw new InvalidArgumentException('Start date must not follow end date.');
        }

        $now ??= new DateTimeImmutable;
        $days = [];
        for ($day = $first; $day <= $last; $day = $day->modify('+1 day')) {
            $days[$day->format('Y-m-d')] = $this->forDate($day, $now);
        }

        return $days;
    }
}
