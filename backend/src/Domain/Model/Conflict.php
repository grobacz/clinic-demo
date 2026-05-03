<?php

declare(strict_types=1);

namespace App\Domain\Model;

final class Conflict
{
    public function __construct(
        private ConflictId $id,
        private PhysicianId $physicianId,
        private AppointmentId $appointmentIdA,
        private AppointmentId $appointmentIdB,
        private \DateTimeImmutable $detectedAt,
        private string $status = 'open',
        private ?\DateTimeImmutable $resolvedAt = null
    ) {
        if (!in_array($this->status, ['open', 'resolved'], true)) {
            throw new \DomainException(sprintf('Invalid conflict status: %s', $this->status));
        }

        if ($this->status === 'open' && $this->resolvedAt !== null) {
            throw new \DomainException('Open conflicts cannot have a resolved timestamp.');
        }
    }

    public function id(): ConflictId
    {
        return $this->id;
    }

    public function physicianId(): PhysicianId
    {
        return $this->physicianId;
    }

    public function appointmentIdA(): AppointmentId
    {
        return $this->appointmentIdA;
    }

    public function appointmentIdB(): AppointmentId
    {
        return $this->appointmentIdB;
    }

    public function detectedAt(): \DateTimeImmutable
    {
        return $this->detectedAt;
    }

    public function status(): string
    {
        return $this->status;
    }

    public function resolve(): void
    {
        $this->status = 'resolved';
        $this->resolvedAt = new \DateTimeImmutable();
    }

    public function resolvedAt(): ?\DateTimeImmutable
    {
        return $this->resolvedAt;
    }
}
