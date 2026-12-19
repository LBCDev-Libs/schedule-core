<?php

declare(strict_types=1);

namespace LBCDev\ScheduleCore;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use LBCDev\ScheduleCore\Exceptions\InvalidScheduleException;
use LBCDev\ScheduleCore\ValueObjects\DaySchedule;
use LBCDev\ScheduleCore\ValueObjects\Period;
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

    /** @var list<ScheduleException> */
    private array $allExceptions;

    /**
     * @param  list<ScheduleException>  $exceptions
     * @param  list<Period>  $periods
     */
    public function __construct(
        public WeeklySchedule $weekly,
        array $exceptions = [],
        string $timezone = 'UTC',
        public array $periods = [],
    ) {
        if (! in_array($timezone, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true)) {
            throw new InvalidScheduleException('invalid_timezone', 'Expected an IANA timezone.');
        }

        $this->timezone = new DateTimeZone($timezone);
        $indexed = [];
        $this->allExceptions = array_values($exceptions);
        foreach ($this->allExceptions as $i => $exception) {
            for ($j = 0; $j < $i; $j++) {
                $other = $this->allExceptions[$j];
                if ($other->spanDays() !== $exception->spanDays()) {
                    continue;
                }
                if ($other->date === $exception->date) {
                    throw new InvalidScheduleException('duplicate_date', 'Duplicate exception date.', ['date' => $exception->date]);
                }
                if ($other->covers($exception->date) || $exception->covers($other->date)) {
                    throw new InvalidScheduleException('overlapping_exceptions', 'Equal-length exceptions overlap.');
                }
            }
            if (! isset($indexed[$exception->date]) || $exception->spanDays() < $indexed[$exception->date]->spanDays()) {
                $indexed[$exception->date] = $exception;
            }
        }

        $seen = [];
        foreach ($periods as $period) {
            foreach ($seen as $other) {
                if ($period->overlaps($other)) {
                    throw new InvalidScheduleException('overlapping_periods', 'Periods of the same type overlap.');
                }
            }
            $seen[] = $period;
        }

        $this->exceptions = $indexed;
        $this->hours = $this->toSpatie();
    }

    public function hasSchedule(): bool
    {
        if (! $this->weekly->isEmpty()) {
            return true;
        }

        foreach ($this->periods as $period) {
            if (! $period->weekly->isEmpty()) {
                return true;
            }
        }

        foreach ($this->allExceptions as $exception) {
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
        return $this->resolveDate($date)['schedule'];
    }

    public function exceptionFor(DateTimeInterface|string $date): ?ScheduleException
    {
        return $this->matchingException($this->localDate($date)->format('Y-m-d'));
    }

    private function matchingException(string $date): ?ScheduleException
    {
        $best = null;
        foreach ($this->allExceptions as $exception) {
            if ($exception->covers($date) && ($best === null || $exception->spanDays() < $best->spanDays())) {
                $best = $exception;
            }
        }

        return $best;
    }

    /** @return array{source: 'exception'|'period'|'weekly', name: ?string, schedule: DaySchedule} */
    public function resolveDate(DateTimeInterface|string $date): array
    {
        $local = $this->localDate($date);
        $key = $local->format('Y-m-d');
        $exception = $this->matchingException($key);
        if ($exception !== null) {
            return ['source' => 'exception', 'name' => $exception->reason, 'schedule' => $exception->schedule];
        }

        $best = null;
        foreach ($this->periods as $period) {
            if ($period->covers($key)) {
                $best = $period;
                if (! $period->yearly) {
                    break;
                }
            }
        }

        return [
            'source' => $best === null ? 'weekly' : 'period',
            'name' => $best?->name,
            'schedule' => ($best?->weekly ?? $this->weekly)->day((int) $local->format('N')),
        ];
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
        $data = ['filters' => [[$this, 'civilHoursForDate']]];
        foreach (self::DAYS as $iso => $name) {
            $data[$name] = self::civilHours($this->weekly->day($iso === 1 ? 7 : $iso - 1), $this->weekly->day($iso));
        }

        return OpeningHours::create($data, $this->timezone, $this->timezone)->setDayLimit(374);
    }

    /**
     * @internal Spatie filter for a civil date, including the previous day's tail.
     *
     * @return list<string>
     */
    public function civilHoursForDate(DateTimeInterface $date): array
    {
        $day = $this->localDate($date);

        return self::civilHours($this->hoursForDate($day->modify('-1 day')), $this->hoursForDate($day));
    }

    /** @return list<string> */
    private static function civilHours(DaySchedule $previous, DaySchedule $day): array
    {
        $ranges = $previous->ranges();
        $last = $ranges[array_key_last($ranges)] ?? null;
        $end = $last?->tailMinutes() ?? 0;
        $start = 0;
        $hours = [];
        foreach ($day->ranges() as $range) {
            if ($range->startMinute > $end) {
                if ($end > $start) {
                    $hours[] = (new TimeRange($start, $end))->toString();
                }
                $start = $range->startMinute;
            }
            $end = max($end, min(1440, $range->endMinute));
        }
        if ($end > $start) {
            $hours[] = (new TimeRange($start, $end))->toString();
        }

        return $hours;
    }
}
