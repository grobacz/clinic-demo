<?php

declare(strict_types=1);

namespace App\Domain\Model;

use App\Domain\Exception\InvalidTimeRangeException;

final readonly class TimeRange
{
    public function __construct(
        private \DateTimeImmutable $start,
        private \DateTimeImmutable $end
    ) {
        if ($this->end <= $this->start) {
            throw InvalidTimeRangeException::endsBeforeStarts($this->start, $this->end);
        }
    }

    public function start(): \DateTimeImmutable
    {
        return $this->start;
    }

    public function end(): \DateTimeImmutable
    {
        return $this->end;
    }

    public function overlaps(self $other): bool
    {
        return $this->start < $other->end && $this->end > $other->start;
    }

    public function duration(): \DateInterval
    {
        return $this->start->diff($this->end);
    }

    public function equals(self $other): bool
    {
        return $this->start == $other->start && $this->end == $other->end;
    }
}
