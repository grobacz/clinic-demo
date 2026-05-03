<?php

declare(strict_types=1);

namespace App\Domain\Service;

use App\Domain\Model\PhysicianId;
use App\Domain\Model\TimeRange;

interface AvailabilityEngine
{
    /**
     * @return TimeRange[]
     */
    public function generateSlots(
        PhysicianId $physicianId,
        \DateTimeImmutable $from,
        \DateTimeImmutable $to
    ): array;
}
