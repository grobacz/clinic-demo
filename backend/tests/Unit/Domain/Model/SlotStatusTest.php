<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Model;

use App\Domain\Model\SlotStatus;
use PHPUnit\Framework\TestCase;

final class SlotStatusTest extends TestCase
{
    public function testFreeIsBookable(): void
    {
        self::assertTrue(SlotStatus::FREE->isBookable());
        self::assertTrue(SlotStatus::FREE->isFree());
        self::assertFalse(SlotStatus::FREE->isBooked());
    }

    public function testHeldIsNotBookable(): void
    {
        self::assertFalse(SlotStatus::HELD->isBookable());
        self::assertFalse(SlotStatus::HELD->isFree());
        self::assertFalse(SlotStatus::HELD->isBooked());
    }

    public function testBookedIsNotBookable(): void
    {
        self::assertFalse(SlotStatus::BOOKED->isBookable());
        self::assertFalse(SlotStatus::BOOKED->isFree());
        self::assertTrue(SlotStatus::BOOKED->isBooked());
    }

    public function testCancelledIsNotBookable(): void
    {
        self::assertFalse(SlotStatus::CANCELLED->isBookable());
        self::assertFalse(SlotStatus::CANCELLED->isFree());
        self::assertFalse(SlotStatus::CANCELLED->isBooked());
    }
}
