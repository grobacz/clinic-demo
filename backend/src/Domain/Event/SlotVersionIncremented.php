<?php

declare(strict_types=1);

namespace App\Domain\Event;

use App\Domain\Model\PhysicianId;
use App\Domain\Model\SlotId;
use App\Domain\Model\Version;

final readonly class SlotVersionIncremented implements DomainEvent
{
    public function __construct(
        private SlotId $slotId,
        private PhysicianId $physicianId,
        private Version $newVersion,
        private \DateTimeImmutable $occurredAt
    ) {
    }

    public function slotId(): SlotId
    {
        return $this->slotId;
    }

    public function physicianId(): PhysicianId
    {
        return $this->physicianId;
    }

    public function newVersion(): Version
    {
        return $this->newVersion;
    }

    public function occurredAt(): \DateTimeImmutable
    {
        return $this->occurredAt;
    }
}
