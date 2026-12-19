<?php

declare(strict_types=1);

namespace LBCDev\ScheduleCore\ValueObjects;

use LBCDev\ScheduleCore\Enums\DayType;
use LBCDev\ScheduleCore\Exceptions\InvalidScheduleException;

final readonly class DaySchedule
{
    /** @param  list<TimeRange>  $ranges */
    private function __construct(public DayType $type, private array $ranges) {}

    public static function closed(): self
    {
        return new self(DayType::Closed, []);
    }

    public static function allDay(): self
    {
        return new self(DayType::AllDay, [new TimeRange(0, 1440)]);
    }

    /** @param  list<TimeRange|string>  $ranges */
    public static function custom(array $ranges): self
    {
        if ($ranges === []) {
            throw new InvalidScheduleException('empty_ranges', 'Custom days require at least one range.');
        }

        $sorted = [];
        foreach ($ranges as $range) {
            if (is_string($range)) {
                $range = self::fromPair(explode('-', $range));
            }
            if (! $range instanceof TimeRange) {
                throw new InvalidScheduleException('invalid_range', 'Expected a time range.');
            }
            $sorted[] = $range;
        }

        usort($sorted, static fn (TimeRange $a, TimeRange $b): int => $a->startMinute <=> $b->startMinute);

        foreach ($sorted as $i => $range) {
            if ($i > 0 && $sorted[$i - 1]->overlaps($range)) {
                throw new InvalidScheduleException('overlap', 'Time ranges overlap.', [
                    'ranges' => [$sorted[$i - 1]->toString(), $range->toString()],
                ]);
            }
        }

        return new self(DayType::Custom, $sorted);
    }

    private static function fromPair(mixed $pair): TimeRange
    {
        if (! is_array($pair) || ! array_is_list($pair) || count($pair) !== 2
            || ! is_string($pair[0]) || ! is_string($pair[1])) {
            throw new InvalidScheduleException('invalid_range', 'Expected two time strings.');
        }

        return TimeRange::fromStrings($pair[0], $pair[1]);
    }

    public function merged(): self
    {
        $merged = [];
        foreach ($this->ranges as $range) {
            $last = array_key_last($merged);
            if ($last !== null && $merged[$last]->touches($range)
                && ($range->endMinute <= 1440 || $range->tailMinutes() < $merged[$last]->startMinute)) {
                $merged[$last] = new TimeRange($merged[$last]->startMinute, $range->endMinute);
            } else {
                $merged[] = $range;
            }
        }

        return new self($this->type, $merged);
    }

    public function isOpenAt(int $minute): bool
    {
        foreach ($this->ranges as $range) {
            if ($range->contains($minute)) {
                return true;
            }
        }

        return false;
    }

    /** @return list<TimeRange> */
    public function ranges(): array
    {
        return $this->ranges;
    }

    public function isClosed(): bool
    {
        return $this->type === DayType::Closed;
    }

    /** @return array{type: string, ranges: list<array{string, string}>} */
    public function toArray(): array
    {
        return [
            'type' => $this->type->value,
            'ranges' => $this->type === DayType::Custom
                ? array_map(static fn (TimeRange $range): array => [$range->start(), $range->end()], $this->ranges)
                : [],
        ];
    }

    /** @param  array{type: string, ranges?: list<array{string, string}>}  $data */
    public static function fromArray(array $data): self
    {
        $ranges = array_key_exists('ranges', $data) ? $data['ranges'] : [];
        if (! is_array($ranges) || ! array_is_list($ranges)) {
            throw new InvalidScheduleException('invalid_range', 'Expected a list of ranges.');
        }

        $type = $data['type'] ?? null;
        if ($type === DayType::Custom->value) {
            return self::custom(array_map(self::fromPair(...), $ranges));
        }
        if ($ranges !== []) {
            throw new InvalidScheduleException('invalid_range', 'Only custom days accept ranges.');
        }

        return match ($type) {
            DayType::Closed->value => self::closed(),
            DayType::AllDay->value => self::allDay(),
            default => throw new InvalidScheduleException('invalid_type', 'Unknown day type.'),
        };
    }
}
