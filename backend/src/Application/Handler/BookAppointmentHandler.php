<?php

declare(strict_types=1);

namespace App\Application\Handler;

use App\Application\Command\BookAppointmentCommand;
use App\Application\Dto\BookingResult;
use App\Application\Event\EventPublisher;
use App\Application\Transaction\TransactionRunner;
use App\Domain\Event\AppointmentBooked;
use App\Domain\Event\ConflictDetected;
use App\Domain\Exception\OptimisticLockException;
use App\Domain\Model\Email;
use App\Domain\Model\Patient;
use App\Domain\Model\SlotId;
use App\Domain\Repository\AppointmentRepository;
use App\Domain\Repository\AppointmentSlotRepository;
use App\Domain\Repository\ConflictRepository;
use App\Domain\Repository\EventStore;
use App\Domain\Repository\IdempotencyStore;
use App\Domain\Service\ConflictDetector;

final class BookAppointmentHandler
{
    public function __construct(
        private AppointmentSlotRepository $slotRepository,
        private AppointmentRepository $appointmentRepository,
        private EventStore $eventStore,
        private ConflictDetector $conflictDetector,
        private ConflictRepository $conflictRepository,
        private IdempotencyStore $idempotencyStore,
        private EventPublisher $eventPublisher,
        private TransactionRunner $transactionRunner,
    ) {
    }

    public function __invoke(BookAppointmentCommand $command): BookingResult
    {
        $cached = $this->idempotencyStore->getResult($command->idempotencyKey);
        if ($cached !== null) {
            return $cached;
        }

        $eventsToPublish = [];

        $result = $this->transactionRunner->run(function () use ($command, &$eventsToPublish): BookingResult {
            $slot = $this->slotRepository->find(SlotId::fromString($command->slotId));
            if ($slot === null) {
                return BookingResult::failure('Slot not found.');
            }

            if (!$slot->isFree()) {
                return BookingResult::failure('Slot is not available.', $slot->version()->value());
            }

            $expectedVersion = $slot->version();

            $patient = new Patient($command->patientName, new Email($command->patientEmail));
            $appointment = $slot->book($patient, $command->idempotencyKey);

            $this->appointmentRepository->save($appointment);

            $success = $this->slotRepository->updateStatusWithVersion(
                $slot->id(),
                $expectedVersion,
                'booked'
            );

            if (!$success) {
                throw OptimisticLockException::versionMismatch();
            }

            $bookedEvent = new AppointmentBooked($appointment, $slot->physicianId(), $slot->version());
            $this->eventStore->append($bookedEvent);
            $eventsToPublish[] = $bookedEvent;

            $conflicts = $this->conflictDetector->detectFor($appointment);
            foreach ($conflicts as $conflict) {
                $this->conflictRepository->save($conflict);
                $conflictEvent = new ConflictDetected($conflict, $slot->physicianId());
                $this->eventStore->append($conflictEvent);
                $eventsToPublish[] = $conflictEvent;
            }

            return BookingResult::success($appointment);
        });

        if ($result->isSuccess()) {
            $this->idempotencyStore->storeResult($command->idempotencyKey, $result);

            foreach ($eventsToPublish as $event) {
                $this->eventPublisher->publish($event);
            }
        }

        return $result;
    }
}
