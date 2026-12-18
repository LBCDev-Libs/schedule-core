<?php

declare(strict_types=1);

namespace LBCDev\ScheduleCore;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use LBCDev\ScheduleCore\Exceptions\InvalidScheduleException;
use LBCDev\ScheduleCore\ValueObjects\DaySchedule;
use LBCDev\ScheduleCore\ValueObjects\ScheduleException;
use LBCDev\ScheduleCore\ValueObjects\TimeRange;
use LBCDev\ScheduleCore\ValueObjects\WeeklySchedule;
use Spatie\OpeningHours\OpeningHours;

final readonly class Schedule
{
    private const DAYS = [1 => 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];

    /** @var array<string, ScheduleException> */
    public array $exceptions;

    public DateTimeZone $timezone;

    private OpeningHours $hours;

    /** @param  list<ScheduleException>  $exceptions */
    public function __construct(
        public WeeklySchedule $weekly,
        array $exceptions = [],
        string $timezone = 'UTC',
    ) {
        if (! in_array($timezone, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true)) {
            throw new InvalidScheduleException('invalid_timezone', 'Expected an IANA timezone.');
        }

        $this->timezone = new DateTimeZone($timezone);
        $indexed = [];
        foreach ($exceptions as $exception) {
            if (isset($indexed[$exception->date])) {
                throw new InvalidScheduleException('duplicate_date', 'Duplicate exception date.', ['date' => $exception->date]);
            }
            $indexed[$exception->date] = $exception;
        }

        $this->exceptions = $indexed;
        $this->hours = $this->toSpatie();
    }

    public function hasSchedule(): bool
    {
        if (! $this->weekly->isEmpty()) {
            return true;
        }

        foreach ($this->exceptions as $exception) {
            if (! $exception->schedule->isClosed()) {
                return true;
            }
        }

        return false;
    }

    public function localDate(DateTimeInterface|string $date): DateTimeImmutable
    {
        return is_string($date)
            ? ScheduleException::parseDate($date, $this->timezone)
            : DateTimeImmutable::createFromInterface($date)->setTimezone($this->timezone)->setTime(0, 0);
    }

    public function hoursForDate(DateTimeInterface|string $date): DaySchedule
    {
        $local = $this->localDate($date);

        return $this->exceptions[$local->format('Y-m-d')]->schedule ?? $this->weekly->day((int) $local->format('N'));
    }

    public function isOpenAt(DateTimeInterface $moment): bool
    {
        return $this->hours->isOpenAt(DateTimeImmutable::createFromInterface($moment));
    }

    public function nextOpen(DateTimeInterface $from): DateTimeImmutable
    {
        return DateTimeImmutable::createFromInterface($this->hours->nextOpen(DateTimeImmutable::createFromInterface($from)));
    }

    public function nextClose(DateTimeInterface $from): DateTimeImmutable
    {
        return DateTimeImmutable::createFromInterface($this->hours->nextClose(DateTimeImmutable::createFromInterface($from)));
    }

    public function toSpatie(): OpeningHours
    {
        $data = ['exceptions' => []];
        foreach (self::DAYS as $iso => $name) {
            $data[$name] = self::strings($this->weekly->day($iso));
        }
        foreach ($this->exceptions as $date => $exception) {
            $data['exceptions'][$date] = self::strings($exception->schedule);
        }

        return OpeningHours::create($data, $this->timezone, $this->timezone);
    }

    /** @return list<string> */
    private static function strings(DaySchedule $day): array
    {
        return array_map(static fn (TimeRange $range): string => $range->toString(), $day->merged()->ranges());
    }
}
