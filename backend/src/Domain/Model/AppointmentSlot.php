<?php

declare(strict_types=1);

namespace App\Domain\Model;

use App\Domain\Exception\SlotNotAvailableException;

class AppointmentSlot
{
    private Version $version;
    private SlotStatus $status;

    public function __construct(
        private SlotId $id,
        private PhysicianId $physicianId,
        private TimeRange $timeRange,
        ?Version $version = null,
        ?SlotStatus $status = null
    ) {
        $this->version = $version ?? new Version(1);
        $this->status = $status ?? SlotStatus::FREE;
    }

    public function id(): SlotId
    {
        return $this->id;
    }

    public function physicianId(): PhysicianId
    {
        return $this->physicianId;
    }

    public function timeRange(): TimeRange
    {
        return $this->timeRange;
    }

    public function version(): Version
    {
        return $this->version;
    }

    public function status(): SlotStatus
    {
        return $this->status;
    }

    public function isFree(): bool
    {
        return $this->status->isFree();
    }

    public function book(Patient $patient, string $idempotencyKey): Appointment
    {
        if (!$this->status->isBookable()) {
            throw SlotNotAvailableException::notFree();
        }

        $this->status = SlotStatus::BOOKED;
        $this->version = $this->version->next();

        return new Appointment(
            AppointmentId::generate(),
            $this->id,
            $patient,
            $idempotencyKey,
            new \DateTimeImmutable()
        );
    }

    public function cancel(): void
    {
        if (!$this->status->isBooked()) {
            throw new \DomainException('Only booked slots can be cancelled.');
        }

        $this->status = SlotStatus::FREE;
        $this->version = $this->version->next();
    }

    public function overlapsWith(self $other): bool
    {
        if (!$this->physicianId->equals($other->physicianId)) {
            return false;
        }

        return $this->timeRange->overlaps($other->timeRange);
    }
}
