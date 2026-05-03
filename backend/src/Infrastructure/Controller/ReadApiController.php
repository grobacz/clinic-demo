<?php

declare(strict_types=1);

namespace App\Infrastructure\Controller;

use App\Application\Handler\FindAvailableSlotsHandler;
use App\Application\Handler\GetAppointmentEventsHandler;
use App\Application\Handler\GetAppointmentHandler;
use App\Application\Handler\GetConflictsHandler;
use App\Application\Query\FindAvailableSlotsQuery;
use App\Application\Query\GetAppointmentEventsQuery;
use App\Application\Query\GetAppointmentQuery;
use App\Application\Query\GetConflictsQuery;
use App\Domain\Model\Appointment;
use App\Domain\Model\AppointmentSlot;
use App\Domain\Model\Conflict;
use App\Infrastructure\Persistence\Doctrine\Entity\DoctrineAppointmentEvent;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class ReadApiController
{
    public function __construct(
        private FindAvailableSlotsHandler $findAvailableSlotsHandler,
        private GetAppointmentHandler $getAppointmentHandler,
        private GetAppointmentEventsHandler $getAppointmentEventsHandler,
        private GetConflictsHandler $getConflictsHandler
    ) {
    }

    #[Route('/api/physicians/{physicianId}/available-slots', name: 'api_available_slots', methods: ['GET'])]
    public function availableSlots(string $physicianId, Request $request): Response
    {
        $dateRange = $this->dateRangeFromRequest($request);
        if ($dateRange instanceof JsonResponse) {
            return $dateRange;
        }

        [$from, $to] = $dateRange;
        $slots = ($this->findAvailableSlotsHandler)(new FindAvailableSlotsQuery($physicianId, $from, $to));

        return new JsonResponse([
            'slots' => array_map($this->serializeSlot(...), $slots),
        ]);
    }

    #[Route('/api/appointments/{appointmentId}', name: 'api_get_appointment', methods: ['GET'])]
    public function appointment(string $appointmentId): Response
    {
        $appointment = ($this->getAppointmentHandler)(new GetAppointmentQuery($appointmentId));
        if ($appointment === null) {
            return new JsonResponse(['error' => 'Appointment not found'], Response::HTTP_NOT_FOUND);
        }

        return new JsonResponse(['appointment' => $this->serializeAppointment($appointment)]);
    }

    #[Route('/api/appointments/{appointmentId}/events', name: 'api_get_appointment_events', methods: ['GET'])]
    public function appointmentEvents(string $appointmentId, Request $request): Response
    {
        $from = $this->optionalDateFromRequest($request, 'from');
        if ($from instanceof JsonResponse) {
            return $from;
        }

        $to = $this->optionalDateFromRequest($request, 'to');
        if ($to instanceof JsonResponse) {
            return $to;
        }

        $events = ($this->getAppointmentEventsHandler)(new GetAppointmentEventsQuery($appointmentId, $from, $to));
        $serializedEvents = [];
        foreach ($events as $event) {
            if ($event instanceof DoctrineAppointmentEvent) {
                $serializedEvents[] = $this->serializeEvent($event);
            }
        }

        return new JsonResponse([
            'events' => $serializedEvents,
        ]);
    }

    #[Route('/api/conflicts', name: 'api_get_conflicts', methods: ['GET'])]
    public function conflicts(Request $request): Response
    {
        $physicianId = $request->query->getString('physicianId');
        if ($physicianId === '') {
            return new JsonResponse(['error' => 'physicianId query parameter is required'], Response::HTTP_BAD_REQUEST);
        }

        $status = $request->query->getString('status', 'open');
        if (!in_array($status, ['open', 'resolved'], true)) {
            return new JsonResponse(['error' => 'status must be open or resolved'], Response::HTTP_BAD_REQUEST);
        }

        $conflicts = ($this->getConflictsHandler)(new GetConflictsQuery($physicianId, $status));

        return new JsonResponse([
            'conflicts' => array_map($this->serializeConflict(...), $conflicts),
        ]);
    }

    /**
     * @return array{0: \DateTimeImmutable, 1: \DateTimeImmutable}|JsonResponse
     */
    private function dateRangeFromRequest(Request $request): array|JsonResponse
    {
        $from = $this->requiredDateFromRequest($request, 'from');
        if ($from instanceof JsonResponse) {
            return $from;
        }

        $to = $this->requiredDateFromRequest($request, 'to');
        if ($to instanceof JsonResponse) {
            return $to;
        }

        if ($from >= $to) {
            return new JsonResponse(['error' => 'from must be before to'], Response::HTTP_BAD_REQUEST);
        }

        return [$from, $to];
    }

    private function requiredDateFromRequest(Request $request, string $name): \DateTimeImmutable|JsonResponse
    {
        $value = $request->query->getString($name);
        if ($value === '') {
            return new JsonResponse(['error' => sprintf('%s query parameter is required', $name)], Response::HTTP_BAD_REQUEST);
        }

        return $this->dateFromString($value, $name);
    }

    private function optionalDateFromRequest(Request $request, string $name): \DateTimeImmutable|JsonResponse|null
    {
        $value = $request->query->getString($name);
        if ($value === '') {
            return null;
        }

        return $this->dateFromString($value, $name);
    }

    private function dateFromString(string $value, string $name): \DateTimeImmutable|JsonResponse
    {
        try {
            return new \DateTimeImmutable($value);
        } catch (\Exception) {
            return new JsonResponse(['error' => sprintf('%s must be a valid date-time', $name)], Response::HTTP_BAD_REQUEST);
        }
    }

    /**
     * @return array{id: string, physicianId: string, startTime: string, endTime: string, version: int, status: string}
     */
    private function serializeSlot(AppointmentSlot $slot): array
    {
        return [
            'id' => $slot->id()->toString(),
            'physicianId' => $slot->physicianId()->toString(),
            'startTime' => $slot->timeRange()->start()->format(\DateTimeInterface::ATOM),
            'endTime' => $slot->timeRange()->end()->format(\DateTimeInterface::ATOM),
            'version' => $slot->version()->value(),
            'status' => $slot->status()->value,
        ];
    }

    /**
     * @return array{id: string, slotId: string, patientName: string, patientEmail: string, idempotencyKey: string, createdAt: string}
     */
    private function serializeAppointment(Appointment $appointment): array
    {
        return [
            'id' => $appointment->id()->toString(),
            'slotId' => $appointment->slotId()->toString(),
            'patientName' => $appointment->patient()->name(),
            'patientEmail' => $appointment->patient()->email()->address(),
            'idempotencyKey' => $appointment->idempotencyKey(),
            'createdAt' => $appointment->createdAt()->format(\DateTimeInterface::ATOM),
        ];
    }

    /**
     * @return array{id: int|null, appointmentId: string, type: string, payload: array<string, mixed>, recordedAt: string}
     */
    private function serializeEvent(DoctrineAppointmentEvent $event): array
    {
        return [
            'id' => $event->getId(),
            'appointmentId' => $event->getAppointmentId(),
            'type' => $event->getType(),
            'payload' => $event->getPayload(),
            'recordedAt' => $event->getRecordedAt()->format(\DateTimeInterface::ATOM),
        ];
    }

    /**
     * @return array{id: string, appointmentIdA: string, appointmentIdB: string, detectedAt: string, status: string, resolvedAt: string|null}
     */
    private function serializeConflict(Conflict $conflict): array
    {
        return [
            'id' => $conflict->id()->toString(),
            'appointmentIdA' => $conflict->appointmentIdA()->toString(),
            'appointmentIdB' => $conflict->appointmentIdB()->toString(),
            'detectedAt' => $conflict->detectedAt()->format(\DateTimeInterface::ATOM),
            'status' => $conflict->status(),
            'resolvedAt' => $conflict->resolvedAt()?->format(\DateTimeInterface::ATOM),
        ];
    }
}
