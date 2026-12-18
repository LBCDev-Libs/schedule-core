<?php

declare(strict_types=1);

namespace LBCDev\ScheduleCore\ValueObjects;

use DateTimeImmutable;
use DateTimeZone;
use LBCDev\ScheduleCore\Exceptions\InvalidScheduleException;

final readonly class ScheduleException
{
    public function __construct(
        public string $date,
        public DaySchedule $schedule,
        public ?string $reason = null,
    ) {
        self::parseDate($date, new DateTimeZone('UTC'));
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
