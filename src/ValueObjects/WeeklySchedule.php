<?php

declare(strict_types=1);

namespace LBCDev\ScheduleCore\ValueObjects;

use LBCDev\ScheduleCore\Enums\DayType;
use LBCDev\ScheduleCore\Exceptions\InvalidScheduleException;

final readonly class WeeklySchedule
{
    private const LABELS = [
        'es' => ['days' => [1 => 'L', 'M', 'X', 'J', 'V', 'S', 'D'], 'all' => '24 h', 'empty' => 'Sin horario'],
        'en' => ['days' => [1 => 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'], 'all' => '24 hours', 'empty' => 'No schedule'],
    ];

    /** @var array<int, DaySchedule> */
    private array $days;

    /** @param  array<int, DaySchedule>  $days */
    public function __construct(array $days = [])
    {
        foreach ($days as $iso => $day) {
            self::validateDay($iso);
            if (! $day instanceof DaySchedule) {
                throw new InvalidScheduleException('invalid_schedule', 'Expected a day schedule.');
            }
        }

        $this->days = array_replace(array_fill(1, 7, DaySchedule::closed()), $days);
        foreach ($this->days as $iso => $day) {
            $ranges = $day->ranges();
            $last = $ranges[array_key_last($ranges)] ?? null;
            $first = $this->days[$iso % 7 + 1]->ranges()[0] ?? null;
            if ($last && $first && $last->tailMinutes() > $first->startMinute) {
                throw new InvalidScheduleException('overlap', 'Time ranges overlap across midnight.', [
                    'ranges' => [$last->toString(), $first->toString()],
                ]);
            }
        }
    }

    private static function validateDay(mixed $iso): void
    {
        if (! is_int($iso) || $iso < 1 || $iso > 7) {
            throw new InvalidScheduleException('invalid_day', 'Expected ISO weekday 1 to 7.', ['day' => $iso]);
        }
    }

    public function day(int $iso): DaySchedule
    {
        self::validateDay($iso);

        return $this->days[$iso];
    }

    /** @param  list<int>  $toDays */
    public function copyDay(int $from, array $toDays): self
    {
        $day = $this->day($from);
        $days = $this->days;
        foreach ($toDays as $iso) {
            self::validateDay($iso);
            $days[$iso] = $day;
        }

        return new self($days);
    }

    /** @param  array<int, array{type: string, ranges?: list<array{string, string}>}>  $data */
    public static function fromArray(array $data): self
    {
        $days = [];
        foreach ($data as $iso => $day) {
            self::validateDay($iso);
            if (! is_array($day)) {
                throw new InvalidScheduleException('invalid_schedule', 'Expected a day definition.');
            }
            $days[$iso] = DaySchedule::fromArray($day);
        }

        return new self($days);
    }

    /** @return array<int, array{type: string, ranges: list<array{string, string}>}> */
    public function toArray(): array
    {
        return array_map(static fn (DaySchedule $day): array => $day->toArray(), $this->days);
    }

    public function isEmpty(): bool
    {
        return $this->openingRange() === null;
    }

    /** @return array{int, int}|null Rounded owner-day hours, possibly beyond 24. */
    public function openingRange(): ?array
    {
        $start = 1440;
        $end = 0;
        foreach ($this->days as $day) {
            foreach ($day->ranges() as $range) {
                $start = min($start, $range->startMinute);
                $end = max($end, $range->endMinute);
            }
        }

        return $end === 0 ? null : [intdiv($start, 60), intdiv($end + 59, 60)];
    }

    public function summary(string $locale = 'es'): string
    {
        $labels = self::LABELS[$locale] ?? self::LABELS['es'];
        $parts = [];
        for ($first = 1; $first <= 7; $first = $last + 1) {
            $day = $this->days[$first];
            $last = $first;
            while ($last < 7 && $this->days[$last + 1] == $day) {
                $last++;
            }

            if ($day->isClosed()) {
                continue;
            }

            $name = $labels['days'][$first];
            if ($last !== $first) {
                $name .= '–'.$labels['days'][$last];
            }

            $hours = $day->type === DayType::AllDay ? $labels['all'] : implode(', ', array_map(
                static fn (TimeRange $range): string => $range->start().'–'.$range->end(),
                $day->ranges(),
            ));
            $parts[] = $name.' '.$hours;
        }

        return $parts === [] ? $labels['empty'] : implode('; ', $parts);
    }
}
