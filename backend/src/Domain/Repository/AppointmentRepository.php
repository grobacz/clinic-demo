<?php

declare(strict_types=1);

namespace App\Domain\Repository;

use App\Domain\Model\Appointment;
use App\Domain\Model\AppointmentId;
use App\Domain\Model\PhysicianId;
use App\Domain\Model\SlotId;

interface AppointmentRepository
{
    public function save(Appointment $appointment): void;

    public function find(AppointmentId $id): ?Appointment;

    public function findBySlotId(SlotId $slotId): ?Appointment;

    /**
     * @return Appointment[]
     */
    public function findByPhysicianAndRange(PhysicianId $physicianId, \DateTimeImmutable $from, \DateTimeImmutable $to): array;

    public function findByIdempotencyKey(string $key): ?Appointment;
}
