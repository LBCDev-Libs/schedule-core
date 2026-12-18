<?php

declare(strict_types=1);

namespace LBCDev\ScheduleCore\ValueObjects;

use LBCDev\ScheduleCore\Exceptions\InvalidScheduleException;

final readonly class TimeRange
{
    public function __construct(public int $startMinute, public int $endMinute)
    {
        if (min($startMinute, $endMinute) < 0 || max($startMinute, $endMinute) > 1440) {
            throw new InvalidScheduleException('invalid_time', 'Minutes must be between 0 and 1440.');
        }

        // TODO: Support overnight ranges once day ownership and exceptions are defined.
        if ($startMinute >= $endMinute) {
            throw new InvalidScheduleException('range_order', 'Start must precede end.');
        }
    }

    public static function fromStrings(string $start, string $end): self
    {
        return new self(self::parse($start), self::parse($end));
    }

    private static function parse(string $time): int
    {
        if (! preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$|^24:00$/D', $time)) {
            throw new InvalidScheduleException('invalid_time', 'Expected HH:MM.', ['time' => $time]);
        }

        return (int) substr($time, 0, 2) * 60 + (int) substr($time, 3);
    }

    private static function format(int $minute): string
    {
        return sprintf('%02d:%02d', intdiv($minute, 60), $minute % 60);
    }

    public function start(): string
    {
        return self::format($this->startMinute);
    }

    public function end(): string
    {
        return self::format($this->endMinute);
    }

    public function durationMinutes(): int
    {
        return $this->endMinute - $this->startMinute;
    }

    public function contains(int $minute): bool
    {
        return $this->startMinute <= $minute && $minute < $this->endMinute;
    }

    public function overlaps(self $other): bool
    {
        return $this->startMinute < $other->endMinute && $other->startMinute < $this->endMinute;
    }

    public function touches(self $other): bool
    {
        return $this->endMinute === $other->startMinute || $other->endMinute === $this->startMinute;
    }

    public function toString(): string
    {
        return $this->start().'-'.$this->end();
    }
}
