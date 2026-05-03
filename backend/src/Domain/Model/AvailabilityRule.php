<?php

declare(strict_types=1);

namespace App\Domain\Model;

final class AvailabilityRule
{
    public function __construct(
        private string $id,
        private PhysicianId $physicianId,
        private int $dayOfWeek, // 1 (Monday) to 7 (Sunday)
        private string $startTime, // HH:MM
        private string $endTime, // HH:MM
        private \DateTimeImmutable $validFrom,
        private ?\DateTimeImmutable $validTo = null
    ) {
        if ($dayOfWeek < 1 || $dayOfWeek > 7) {
            throw new \DomainException('Day of week must be between 1 and 7.');
        }
    }

    public function id(): string
    {
        return $this->id;
    }

    public function physicianId(): PhysicianId
    {
        return $this->physicianId;
    }

    public function dayOfWeek(): int
    {
        return $this->dayOfWeek;
    }

    public function startTime(): string
    {
        return $this->startTime;
    }

    public function endTime(): string
    {
        return $this->endTime;
    }

    public function validFrom(): \DateTimeImmutable
    {
        return $this->validFrom;
    }

    public function validTo(): ?\DateTimeImmutable
    {
        return $this->validTo;
    }
}
