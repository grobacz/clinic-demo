<?php

declare(strict_types=1);

namespace App\Domain\Event;

use App\Domain\Model\Conflict;
use App\Domain\Model\PhysicianId;

final readonly class ConflictDetected implements DomainEvent
{
    public function __construct(
        private Conflict $conflict,
        private PhysicianId $physicianId
    ) {
    }

    public function conflict(): Conflict
    {
        return $this->conflict;
    }

    public function physicianId(): PhysicianId
    {
        return $this->physicianId;
    }

    public function occurredAt(): \DateTimeImmutable
    {
        return $this->conflict->detectedAt();
    }
}
