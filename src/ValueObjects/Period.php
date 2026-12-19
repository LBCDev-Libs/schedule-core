<?php

declare(strict_types=1);

namespace LBCDev\ScheduleCore\ValueObjects;

use DateTimeZone;
use LBCDev\ScheduleCore\Exceptions\InvalidScheduleException;

final readonly class Period
{
    private function __construct(
        public string $name,
        public string $start,
        public string $end,
        public WeeklySchedule $weekly,
        public bool $yearly,
    ) {
        $prefix = $yearly ? '2000-' : '';
        $utc = new DateTimeZone('UTC');
        ScheduleException::parseDate($prefix.$start, $utc);
        ScheduleException::parseDate($prefix.$end, $utc);
        if (! $yearly && $start > $end) {
            throw new InvalidScheduleException('invalid_date_range', 'Period end must not precede start.');
        }
    }

    public static function between(string $name, string $startDate, string $endDate, WeeklySchedule $weekly): self
    {
        return new self($name, $startDate, $endDate, $weekly, false);
    }

    public static function yearly(string $name, string $startMonthDay, string $endMonthDay, WeeklySchedule $weekly): self
    {
        return new self($name, $startMonthDay, $endMonthDay, $weekly, true);
    }

    public function covers(string $date): bool
    {
        ScheduleException::parseDate($date, new DateTimeZone('UTC'));

        return $this->contains($this->yearly ? substr($date, 5) : $date);
    }

    private function contains(string $key): bool
    {
        return $this->start > $this->end
            ? $key >= $this->start || $key <= $this->end
            : $key >= $this->start && $key <= $this->end;
    }

    public function overlaps(self $other): bool
    {
        return $this->yearly === $other->yearly
            && ($this->contains($other->start) || $other->contains($this->start));
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'type' => $this->yearly ? 'yearly' : 'between',
            'start' => $this->start,
            'end' => $this->end,
            'weekly' => $this->weekly->toArray(),
        ];
    }

    /** @param  array<string, mixed>  $data */
    public static function fromArray(array $data): self
    {
        if (! is_string($data['name'] ?? null) || ! is_string($data['start'] ?? null)
            || ! is_string($data['end'] ?? null) || ! is_array($data['weekly'] ?? null)
            || ! in_array($data['type'] ?? null, ['between', 'yearly'], true)) {
            throw new InvalidScheduleException('invalid_period', 'Invalid period definition.');
        }

        return new self($data['name'], $data['start'], $data['end'], WeeklySchedule::fromArray($data['weekly']), $data['type'] === 'yearly');
    }
}
