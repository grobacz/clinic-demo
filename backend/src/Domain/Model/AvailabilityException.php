<?php

declare(strict_types=1);

namespace App\Domain\Model;

final class AvailabilityException
{
    public function __construct(
        private string $id,
        private PhysicianId $physicianId,
        private \DateTimeImmutable $date,
        private bool $isAvailable,
        private ?string $reason = null
    ) {
    }

    public function id(): string
    {
        return $this->id;
    }

    public function physicianId(): PhysicianId
    {
        return $this->physicianId;
    }

    public function date(): \DateTimeImmutable
    {
        return $this->date;
    }

    public function isAvailable(): bool
    {
        return $this->isAvailable;
    }

    public function reason(): ?string
    {
        return $this->reason;
    }
}
