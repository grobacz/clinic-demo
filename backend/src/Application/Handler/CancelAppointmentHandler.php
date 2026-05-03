<?php

declare(strict_types=1);

namespace App\Application\Handler;

use App\Application\Command\CancelAppointmentCommand;
use App\Application\Event\EventPublisher;
use App\Domain\Event\AppointmentCancelled;
use App\Domain\Model\AppointmentId;
use App\Domain\Repository\AppointmentRepository;
use App\Domain\Repository\AppointmentSlotRepository;
use App\Domain\Repository\EventStore;

final class CancelAppointmentHandler
{
    public function __construct(
        private AppointmentRepository $appointmentRepository,
        private AppointmentSlotRepository $slotRepository,
        private EventStore $eventStore,
        private EventPublisher $eventPublisher,
    ) {
    }

    public function __invoke(CancelAppointmentCommand $command): void
    {
        $appointment = $this->appointmentRepository->find(AppointmentId::fromString($command->appointmentId));
        if ($appointment === null) {
            throw new \DomainException('Appointment not found.');
        }

        $slot = $this->slotRepository->find($appointment->slotId());
        if ($slot === null) {
            throw new \DomainException('Slot not found.');
        }

        $slot->cancel();
        $this->slotRepository->save($slot);

        $event = new AppointmentCancelled($appointment->id(), $slot->physicianId(), new \DateTimeImmutable(), $slot->version());
        $this->eventStore->append($event);
        $this->eventPublisher->publish($event);
    }
}
