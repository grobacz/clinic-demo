<?php

declare(strict_types=1);

namespace App\Domain\Event;

use App\Domain\Model\Appointment;
use App\Domain\Model\PhysicianId;
use App\Domain\Model\Version;

final readonly class AppointmentBooked implements DomainEvent
{
    public function __construct(
        private Appointment $appointment,
        private PhysicianId $physicianId,
        private Version $slotVersion
    ) {
    }

    public function appointment(): Appointment
    {
        return $this->appointment;
    }

    public function physicianId(): PhysicianId
    {
        return $this->physicianId;
    }

    public function slotVersion(): Version
    {
        return $this->slotVersion;
    }

    public function occurredAt(): \DateTimeImmutable
    {
        return $this->appointment->createdAt();
    }
}
