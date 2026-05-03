<?php

declare(strict_types=1);

namespace App\Domain\Event;

use App\Domain\Model\AppointmentId;
use App\Domain\Model\PhysicianId;
use App\Domain\Model\Version;

final readonly class AppointmentCancelled implements DomainEvent
{
    public function __construct(
        private AppointmentId $appointmentId,
        private PhysicianId $physicianId,
        private \DateTimeImmutable $cancelledAt,
        private Version $slotVersion
    ) {
    }

    public function appointmentId(): AppointmentId
    {
        return $this->appointmentId;
    }

    public function physicianId(): PhysicianId
    {
        return $this->physicianId;
    }

    public function cancelledAt(): \DateTimeImmutable
    {
        return $this->cancelledAt;
    }

    public function slotVersion(): Version
    {
        return $this->slotVersion;
    }

    public function occurredAt(): \DateTimeImmutable
    {
        return $this->cancelledAt;
    }
}
