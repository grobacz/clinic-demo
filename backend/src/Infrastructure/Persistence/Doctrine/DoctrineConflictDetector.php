<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine;

use App\Domain\Model\Appointment;
use App\Domain\Model\Conflict;
use App\Domain\Model\ConflictId;
use App\Domain\Model\TimeRange;
use App\Domain\Repository\AppointmentRepository;
use App\Domain\Repository\AppointmentSlotRepository;
use App\Domain\Repository\ConflictRepository;
use App\Domain\Service\ConflictDetector;

final class DoctrineConflictDetector implements ConflictDetector
{
    public function __construct(
        private AppointmentRepository $appointmentRepository,
        private AppointmentSlotRepository $slotRepository,
        private ConflictRepository $conflictRepository
    ) {
    }

    public function detectFor(Appointment $newAppointment): array
    {
        $newSlot = $this->slotRepository->find($newAppointment->slotId());
        if ($newSlot === null) {
            return [];
        }

        $physicianId = $newSlot->physicianId();
        $timeRange = $newSlot->timeRange();

        $overlappingAppointments = $this->findOverlappingAppointments(
            $physicianId,
            $timeRange,
            $newAppointment->id()
        );

        $conflicts = [];
        foreach ($overlappingAppointments as $overlapping) {
            if ($this->conflictAlreadyExists($newAppointment->id(), $overlapping->id())) {
                continue;
            }

            $conflicts[] = new Conflict(
                ConflictId::generate(),
                $physicianId,
                $newAppointment->id(),
                $overlapping->id(),
                new \DateTimeImmutable()
            );
        }

        return $conflicts;
    }

    private function conflictAlreadyExists(\App\Domain\Model\AppointmentId $idA, \App\Domain\Model\AppointmentId $idB): bool
    {
        return $this->conflictRepository->existsBetween($idA, $idB);
    }

    /**
     * @return Appointment[]
     */
    private function findOverlappingAppointments(
        \App\Domain\Model\PhysicianId $physicianId,
        TimeRange $timeRange,
        \App\Domain\Model\AppointmentId $excludeAppointmentId
    ): array {
        $appointments = $this->appointmentRepository->findByPhysicianAndRange(
            $physicianId,
            $timeRange->start(),
            $timeRange->end()
        );

        return array_filter(
            $appointments,
            static fn (Appointment $a) => !$a->id()->equals($excludeAppointmentId)
        );
    }
}
