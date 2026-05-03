<?php

declare(strict_types=1);

namespace App\Infrastructure\Controller;

use App\Application\Command\BookAppointmentCommand;
use App\Application\Handler\BookAppointmentHandler;
use App\Domain\Exception\OptimisticLockException;
use App\Infrastructure\Persistence\Doctrine\Repository\AppointmentSlotRepository;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class BookAppointmentController
{
    public function __construct(
        private BookAppointmentHandler $handler,
        private AppointmentSlotRepository $slotRepository
    ) {
    }

    #[Route('/api/appointments/book', name: 'api_book_appointment', methods: ['POST'])]
    public function __invoke(Request $request): Response
    {
        $data = json_decode($request->getContent(), true);
        if (!is_array($data)) {
            return new JsonResponse(['error' => 'Invalid JSON'], Response::HTTP_BAD_REQUEST);
        }

        $physicianId = is_string($data['physicianId'] ?? null) ? $data['physicianId'] : '';
        $slotId = is_string($data['slotId'] ?? null) ? $data['slotId'] : '';
        $patientName = is_string($data['patientName'] ?? null) ? $data['patientName'] : '';
        $patientEmail = is_string($data['patientEmail'] ?? null) ? $data['patientEmail'] : '';
        $idempotencyKey = is_string($data['idempotencyKey'] ?? null) ? $data['idempotencyKey'] : '';
        $expectedVersion = is_int($data['expectedVersion'] ?? null) ? $data['expectedVersion'] : 1;

        $command = new BookAppointmentCommand(
            $physicianId,
            $slotId,
            $patientName,
            $patientEmail,
            $idempotencyKey,
            $expectedVersion
        );

        try {
            $result = ($this->handler)($command);
        } catch (OptimisticLockException $e) {
            $slot = $this->slotRepository->find(
                \App\Domain\Model\SlotId::fromString($command->slotId)
            );
            $version = $slot !== null ? $slot->version()->value() : 0;

            return new JsonResponse(
                ['error' => 'Slot was modified by another transaction', 'currentVersion' => $version],
                Response::HTTP_CONFLICT
            );
        }

        if (!$result->isSuccess()) {
            return new JsonResponse(
                ['error' => $result->error()],
                Response::HTTP_BAD_REQUEST
            );
        }

        $appointment = $result->appointment();

        if ($appointment === null) {
            return new JsonResponse(['error' => 'Booking failed'], Response::HTTP_BAD_REQUEST);
        }

        $responseData = [
            'id' => $appointment->id()->toString(),
            'slotId' => $appointment->slotId()->toString(),
            'patientName' => $appointment->patient()->name(),
            'patientEmail' => $appointment->patient()->email()->address(),
            'idempotencyKey' => $appointment->idempotencyKey(),
            'createdAt' => $appointment->createdAt()->format(\DateTimeInterface::ATOM),
        ];

        return new JsonResponse($responseData, Response::HTTP_CREATED);
    }
}
