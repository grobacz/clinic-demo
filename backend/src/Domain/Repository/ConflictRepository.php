<?php

declare(strict_types=1);

namespace App\Domain\Repository;

use App\Domain\Model\AppointmentId;
use App\Domain\Model\Conflict;
use App\Domain\Model\ConflictId;
use App\Domain\Model\PhysicianId;

interface ConflictRepository
{
    public function save(Conflict $conflict): void;

    public function find(ConflictId $id): ?Conflict;

    /**
     * @return Conflict[]
     */
    public function findByPhysicianAndStatus(PhysicianId $physicianId, string $status): array;

    public function existsBetween(AppointmentId $appointmentIdA, AppointmentId $appointmentIdB): bool;
}
