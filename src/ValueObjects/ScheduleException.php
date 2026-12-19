<?php

declare(strict_types=1);

namespace LBCDev\ScheduleCore\ValueObjects;

use DateTimeImmutable;
use DateTimeZone;
use LBCDev\ScheduleCore\Exceptions\InvalidScheduleException;

final readonly class ScheduleException
{
    private int $days;

    public function __construct(
        public string $date,
        public DaySchedule $schedule,
        public ?string $reason = null,
        public ?string $endDate = null,
    ) {
        $utc = new DateTimeZone('UTC');
        $start = self::parseDate($date, $utc);
        $end = $endDate === null ? $start : self::parseDate($endDate, $utc);
        $this->days = $start->diff($end)->days + 1;
        if ($end < $start || $this->days > 366) {
            throw new InvalidScheduleException('invalid_date_range', 'Expected 1 to 366 consecutive days.');
        }
    }

    public function covers(string $date): bool
    {
        return $this->date <= $date && $date <= ($this->endDate ?? $this->date);
    }

    public function spanDays(): int
    {
        return $this->days;
    }

    public function isRange(): bool
    {
        return $this->days > 1;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'date' => $this->date,
            'end_date' => $this->endDate,
            ...$this->schedule->toArray(),
            'reason' => $this->reason,
        ];
    }

    /** @param  array<string, mixed>  $data */
    public static function fromArray(array $data): self
    {
        if (! is_string($data['date'] ?? null)
            || (isset($data['end_date']) && ! is_string($data['end_date']))
            || (isset($data['reason']) && ! is_string($data['reason']))) {
            throw new InvalidScheduleException('invalid_exception', 'Invalid exception definition.');
        }

        return new self($data['date'], DaySchedule::fromArray($data), $data['reason'] ?? null, $data['end_date'] ?? null);
    }

    /** @internal */
    public static function parseDate(string $date, DateTimeZone $timezone): DateTimeImmutable
    {
        if (preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $date)) {
            $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date, $timezone);
            if ($parsed && $parsed->format('Y-m-d') === $date && ! str_starts_with($date, '0000')) {
                return $parsed;
            }
        }

        throw new InvalidScheduleException('invalid_date', 'Expected a valid Y-m-d date.', ['date' => $date]);
    }
}
