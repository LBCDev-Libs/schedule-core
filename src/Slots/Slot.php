<?php

declare(strict_types=1);

namespace LBCDev\ScheduleCore\Slots;

use DateTimeImmutable;
use InvalidArgumentException;

final readonly class Slot
{
    public function __construct(
        public DateTimeImmutable $start,
        public DateTimeImmutable $end,
        public int $capacity = 1,
    ) {
        if ($end <= $start || $capacity < 1) {
            throw new InvalidArgumentException('Slot duration and capacity must be positive.');
        }
    }
}
