<?php

declare(strict_types=1);

namespace App\Domain\Exception;

final class SlotNotAvailableException extends \DomainException
{
    public static function notFree(): self
    {
        return new self('Slot is not available for booking.');
    }

    public static function alreadyBooked(): self
    {
        return new self('Slot is already booked.');
    }
}
