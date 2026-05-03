<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Repository;

use App\Domain\Event\AppointmentBooked;
use App\Domain\Event\AppointmentCancelled;
use App\Domain\Event\ConflictDetected;
use App\Domain\Event\DomainEvent;
use App\Domain\Event\SlotVersionIncremented;
use App\Domain\Model\AppointmentId;
use App\Domain\Repository\EventStore as EventStoreInterface;
use App\Infrastructure\Persistence\Doctrine\Entity\DoctrineAppointmentEvent;
use Doctrine\ORM\EntityManagerInterface;

final class EventStore implements EventStoreInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager
    ) {
    }

    public function append(DomainEvent $event): void
    {
        $doctrineEvent = match (true) {
            $event instanceof AppointmentBooked => new DoctrineAppointmentEvent(
                $event->appointment()->id()->toString(),
                'created',
                [
                    'patientName' => $event->appointment()->patient()->name(),
                    'patientEmail' => $event->appointment()->patient()->email()->address(),
                    'slotId' => $event->appointment()->slotId()->toString(),
                    'physicianId' => $event->physicianId()->toString(),
                ],
                $event->occurredAt()
            ),
            $event instanceof AppointmentCancelled => new DoctrineAppointmentEvent(
                $event->appointmentId()->toString(),
                'cancelled',
                ['physicianId' => $event->physicianId()->toString()],
                $event->cancelledAt()
            ),
            $event instanceof ConflictDetected => new DoctrineAppointmentEvent(
                $event->conflict()->appointmentIdA()->toString(),
                'conflict_detected',
                [
                    'conflictId' => $event->conflict()->id()->toString(),
                    'appointmentIdB' => $event->conflict()->appointmentIdB()->toString(),
                    'physicianId' => $event->physicianId()->toString(),
                ],
                $event->occurredAt()
            ),
            $event instanceof SlotVersionIncremented => new DoctrineAppointmentEvent(
                $event->slotId()->toString(),
                'version_incremented',
                [
                    'newVersion' => $event->newVersion()->value(),
                    'physicianId' => $event->physicianId()->toString(),
                ],
                $event->occurredAt()
            ),
            default => throw new \RuntimeException('Unsupported event type: '.get_class($event)),
        };

        $this->entityManager->persist($doctrineEvent);
        $this->entityManager->flush();
    }

    public function streamFor(AppointmentId $appointmentId, ?\DateTimeImmutable $from = null, ?\DateTimeImmutable $to = null): array
    {
        $qb = $this->entityManager->createQueryBuilder();
        $qb->select('e')
            ->from(DoctrineAppointmentEvent::class, 'e')
            ->where('e.appointmentId = :appointmentId')
            ->setParameter('appointmentId', $appointmentId->toString())
            ->orderBy('e.recordedAt', 'ASC');

        if ($from !== null) {
            $qb->andWhere('e.recordedAt >= :from')
                ->setParameter('from', $from);
        }

        if ($to !== null) {
            $qb->andWhere('e.recordedAt < :to')
                ->setParameter('to', $to);
        }

        $results = $qb->getQuery()->getResult();

        $events = [];
        if (is_array($results)) {
            foreach ($results as $e) {
                if ($e instanceof DoctrineAppointmentEvent) {
                    $events[] = $e;
                }
            }
        }

        return $events;
    }
}
