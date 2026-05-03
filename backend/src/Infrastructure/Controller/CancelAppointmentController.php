<?php

declare(strict_types=1);

namespace App\Infrastructure\Controller;

use App\Application\Command\CancelAppointmentCommand;
use App\Application\Handler\CancelAppointmentHandler;
use App\Domain\Model\AppointmentId;
use App\Infrastructure\Persistence\Doctrine\Entity\DoctrineAppointment;
use App\Infrastructure\Persistence\Doctrine\Repository\AppointmentRepository;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class CancelAppointmentController
{
    public function __construct(
        private CancelAppointmentHandler $handler,
        private AppointmentRepository $appointmentRepository
    ) {
    }

    #[Route('/api/appointments/{appointmentId}/cancel', name: 'api_cancel_appointment', methods: ['POST'])]
    public function __invoke(string $appointmentId): Response
    {
        $appointment = $this->appointmentRepository->find(
            AppointmentId::fromString($appointmentId)
        );

        if ($appointment === null) {
            return new JsonResponse(['error' => 'Appointment not found'], Response::HTTP_NOT_FOUND);
        }

        ($this->handler)(new CancelAppointmentCommand($appointmentId));

        $refreshed = $this->appointmentRepository->find(
            AppointmentId::fromString($appointmentId)
        );

        if ($refreshed === null) {
            return new JsonResponse(['error' => 'Appointment not found after cancellation'], Response::HTTP_NOT_FOUND);
        }

        return new JsonResponse(['appointment' => DoctrineAppointment::fromDomain($refreshed)]);
    }
}
