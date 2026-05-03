<?php

declare(strict_types=1);

namespace App\Domain\Repository;

use App\Domain\Model\AppointmentSlot;
use App\Domain\Model\PhysicianId;
use App\Domain\Model\SlotId;
use App\Domain\Model\Version;

interface AppointmentSlotRepository
{
    public function save(AppointmentSlot $slot): void;

    public function find(SlotId $id): ?AppointmentSlot;

    /**
     * @return AppointmentSlot[]
     */
    public function findByPhysicianAndRange(PhysicianId $physicianId, \DateTimeImmutable $from, \DateTimeImmutable $to): array;

    /**
     * Attempts to update the slot status with optimistic locking.
     * Returns true if the update succeeded, false if version mismatch.
     */
    public function updateStatusWithVersion(SlotId $id, Version $expectedVersion, string $newStatus): bool;
}
