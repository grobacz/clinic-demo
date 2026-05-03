<?php

declare(strict_types=1);

namespace App\Domain\Exception;

final class InvalidTimeRangeException extends \DomainException
{
    public static function endsBeforeStarts(\DateTimeImmutable $start, \DateTimeImmutable $end): self
    {
        return new self(sprintf(
            'Time range end (%s) must be after start (%s).',
            $end->format('c'),
            $start->format('c')
        ));
    }
}
