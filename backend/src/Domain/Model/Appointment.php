<?php

declare(strict_types=1);

namespace App\Domain\Model;

final class Appointment
{
    public function __construct(
        private AppointmentId $id,
        private SlotId $slotId,
        private Patient $patient,
        private string $idempotencyKey,
        private \DateTimeImmutable $createdAt
    ) {
        if (trim($this->idempotencyKey) === '') {
            throw new \DomainException('Idempotency key cannot be empty.');
        }
    }

    public function id(): AppointmentId
    {
        return $this->id;
    }

    public function slotId(): SlotId
    {
        return $this->slotId;
    }

    public function patient(): Patient
    {
        return $this->patient;
    }

    public function idempotencyKey(): string
    {
        return $this->idempotencyKey;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
