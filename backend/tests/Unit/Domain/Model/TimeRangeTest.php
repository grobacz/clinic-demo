<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Model;

use App\Domain\Exception\InvalidTimeRangeException;
use App\Domain\Model\TimeRange;
use PHPUnit\Framework\TestCase;

final class TimeRangeTest extends TestCase
{
    public function testCanCreateValidRange(): void
    {
        $start = new \DateTimeImmutable('2024-01-01 10:00:00');
        $end = new \DateTimeImmutable('2024-01-01 11:00:00');
        $range = new TimeRange($start, $end);

        self::assertSame($start, $range->start());
        self::assertSame($end, $range->end());
    }

    public function testThrowsWhenEndIsBeforeStart(): void
    {
        $this->expectException(InvalidTimeRangeException::class);

        new TimeRange(
            new \DateTimeImmutable('2024-01-01 11:00:00'),
            new \DateTimeImmutable('2024-01-01 10:00:00')
        );
    }

    public function testThrowsWhenEndEqualsStart(): void
    {
        $this->expectException(InvalidTimeRangeException::class);

        $same = new \DateTimeImmutable('2024-01-01 10:00:00');
        new TimeRange($same, $same);
    }

    public function testOverlapsReturnsTrueForOverlappingRanges(): void
    {
        $a = new TimeRange(
            new \DateTimeImmutable('2024-01-01 10:00:00'),
            new \DateTimeImmutable('2024-01-01 12:00:00')
        );
        $b = new TimeRange(
            new \DateTimeImmutable('2024-01-01 11:00:00'),
            new \DateTimeImmutable('2024-01-01 13:00:00')
        );

        self::assertTrue($a->overlaps($b));
        self::assertTrue($b->overlaps($a));
    }

    public function testOverlapsReturnsFalseForNonOverlappingRanges(): void
    {
        $a = new TimeRange(
            new \DateTimeImmutable('2024-01-01 10:00:00'),
            new \DateTimeImmutable('2024-01-01 11:00:00')
        );
        $b = new TimeRange(
            new \DateTimeImmutable('2024-01-01 11:00:00'),
            new \DateTimeImmutable('2024-01-01 12:00:00')
        );

        self::assertFalse($a->overlaps($b));
    }

    public function testDuration(): void
    {
        $range = new TimeRange(
            new \DateTimeImmutable('2024-01-01 10:00:00'),
            new \DateTimeImmutable('2024-01-01 11:30:00')
        );

        self::assertSame(1, $range->duration()->h);
        self::assertSame(30, $range->duration()->i);
    }

    public function testEquals(): void
    {
        $a = new TimeRange(
            new \DateTimeImmutable('2024-01-01 10:00:00'),
            new \DateTimeImmutable('2024-01-01 11:00:00')
        );
        $b = new TimeRange(
            new \DateTimeImmutable('2024-01-01 10:00:00'),
            new \DateTimeImmutable('2024-01-01 11:00:00')
        );

        self::assertTrue($a->equals($b));
    }
}
