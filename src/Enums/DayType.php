<?php

declare(strict_types=1);

namespace LBCDev\ScheduleCore\Enums;

enum DayType: string
{
    case Closed = 'closed';
    case AllDay = 'all_day';
    case Custom = 'custom';
}
