<?php

declare(strict_types=1);

namespace App\Application\Handler;

use App\Application\Query\FindAvailableSlotsQuery;
use App\Domain\Model\AppointmentSlot;
use App\Domain\Model\PhysicianId;
use App\Domain\Repository\AppointmentSlotRepository;

final class FindAvailableSlotsHandler
{
    public function __construct(
        private AppointmentSlotRepository $slotRepository
    ) {
    }

    /**
     * @return AppointmentSlot[]
     */
    public function __invoke(FindAvailableSlotsQuery $query): array
    {
        return array_values(array_filter($this->slotRepository->findByPhysicianAndRange(
            PhysicianId::fromString($query->physicianId),
            $query->from,
            $query->to
        ), static fn (AppointmentSlot $slot): bool => $slot->isFree()));
    }
}
