<?php

declare(strict_types=1);

namespace App\Domain\Model;

enum SlotStatus: string
{
    case FREE = 'free';
    case HELD = 'held';
    case BOOKED = 'booked';
    case CANCELLED = 'cancelled';

    public function isBookable(): bool
    {
        return $this === self::FREE;
    }

    public function isBooked(): bool
    {
        return $this === self::BOOKED;
    }

    public function isFree(): bool
    {
        return $this === self::FREE;
    }
}
