<?php

declare(strict_types=1);

namespace LBCDev\ScheduleCore\Tests;

use LBCDev\ScheduleCore\Exceptions\InvalidScheduleException;
use LBCDev\ScheduleCore\ValueObjects\TimeRange;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TimeRangeTest extends TestCase
{
    public function test_half_open_interval(): void
    {
        $range = TimeRange::fromStrings('09:05', '14:00');
        self::assertSame('09:05', $range->start());
        self::assertSame('14:00', $range->end());
        self::assertSame('09:05-14:00', $range->toString());
        self::assertSame(295, $range->durationMinutes());
        self::assertFalse($range->contains(544));
        self::assertTrue($range->contains(545));
        self::assertTrue($range->contains(839));
        self::assertFalse($range->contains(840));
        self::assertSame('00:00-24:00', (new TimeRange(0, 1440))->toString());
    }

    public function test_overlap_and_adjacency_are_symmetric(): void
    {
        $a = new TimeRange(30, 60);
        $b = new TimeRange(60, 90);
        $c = new TimeRange(35, 40);
        self::assertTrue($a->touches($b));
        self::assertTrue($b->touches($a));
        self::assertFalse($a->overlaps($b));
        self::assertFalse($b->overlaps($a));
        self::assertTrue($a->overlaps($c));
        self::assertTrue($c->overlaps($a));
        self::assertFalse($a->touches($c));
        self::assertFalse($b->touches($c));
    }

    /** @return list<array{string, string, string}> */
    public static function invalidRanges(): array
    {
        return [
            ['9:00', '10:00', 'invalid_time'],
            ['09:60', '10:00', 'invalid_time'],
            ['09:00', '24:01', 'invalid_time'],
            ['09:00', "10:00\n", 'invalid_time'],
            ['09:00', '09:00', 'range_order'],
            ['00:00', '00:00', 'range_order'],
            ['24:00', '02:00', 'invalid_time'],
        ];
    }

    #[DataProvider('invalidRanges')]
    public function test_invalid_range(string $start, string $end, string $code): void
    {
        try {
            TimeRange::fromStrings($start, $end);
            self::fail('Expected invalid range.');
        } catch (InvalidScheduleException $error) {
            self::assertSame($code, $error->getErrorCode());
        }
    }

    public function test_minute_bounds(): void
    {
        $this->expectException(InvalidScheduleException::class);
        new TimeRange(-1, 1441);
    }
}
