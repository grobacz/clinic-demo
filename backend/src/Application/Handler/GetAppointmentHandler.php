<?php

declare(strict_types=1);

namespace App\Application\Handler;

use App\Application\Query\GetAppointmentQuery;
use App\Domain\Model\Appointment;
use App\Domain\Model\AppointmentId;
use App\Domain\Repository\AppointmentRepository;

final class GetAppointmentHandler
{
    public function __construct(
        private AppointmentRepository $appointmentRepository
    ) {
    }

    public function __invoke(GetAppointmentQuery $query): ?Appointment
    {
        return $this->appointmentRepository->find(AppointmentId::fromString($query->appointmentId));
    }
}
