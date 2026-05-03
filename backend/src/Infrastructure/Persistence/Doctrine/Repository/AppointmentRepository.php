<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Repository;

use App\Domain\Model\Appointment;
use App\Domain\Model\AppointmentId;
use App\Domain\Model\PhysicianId;
use App\Domain\Model\SlotId;
use App\Domain\Repository\AppointmentRepository as AppointmentRepositoryInterface;
use App\Infrastructure\Persistence\Doctrine\Entity\DoctrineAppointment;
use Doctrine\ORM\EntityManagerInterface;

final class AppointmentRepository implements AppointmentRepositoryInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager
    ) {
    }

    public function save(Appointment $appointment): void
    {
        $doctrineAppointment = DoctrineAppointment::fromDomain($appointment);
        $this->entityManager->persist($doctrineAppointment);
        $this->entityManager->flush();
    }

    public function find(AppointmentId $id): ?Appointment
    {
        $doctrineAppointment = $this->entityManager->find(DoctrineAppointment::class, $id->toString());

        return $doctrineAppointment instanceof DoctrineAppointment ? $doctrineAppointment->toDomain() : null;
    }

    public function findBySlotId(SlotId $slotId): ?Appointment
    {
        $qb = $this->entityManager->createQueryBuilder();
        $qb->select('a')
            ->from(DoctrineAppointment::class, 'a')
            ->where('a.slotId = :slotId')
            ->setParameter('slotId', $slotId->toString());

        $result = $qb->getQuery()->getOneOrNullResult();

        return $result instanceof DoctrineAppointment ? $result->toDomain() : null;
    }

    public function findByPhysicianAndRange(PhysicianId $physicianId, \DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        $qb = $this->entityManager->createQueryBuilder();
        $qb->select('a')
            ->from(DoctrineAppointment::class, 'a')
            ->innerJoin(
                \App\Infrastructure\Persistence\Doctrine\Entity\DoctrineAppointmentSlot::class,
                's',
                'WITH',
                'a.slotId = s.id'
            )
            ->where('s.physicianId = :physicianId')
            ->andWhere('s.startTime >= :from')
            ->andWhere('s.startTime < :to')
            ->setParameter('physicianId', $physicianId->toString())
            ->setParameter('from', $from)
            ->setParameter('to', $to);

        $results = $qb->getQuery()->getResult();

        $appointments = [];
        if (is_array($results)) {
            foreach ($results as $a) {
                if ($a instanceof DoctrineAppointment) {
                    $appointments[] = $a->toDomain();
                }
            }
        }

        return $appointments;
    }

    public function findByIdempotencyKey(string $key): ?Appointment
    {
        $qb = $this->entityManager->createQueryBuilder();
        $qb->select('a')
            ->from(DoctrineAppointment::class, 'a')
            ->where('a.idempotencyKey = :key')
            ->setParameter('key', $key);

        $result = $qb->getQuery()->getOneOrNullResult();

        return $result instanceof DoctrineAppointment ? $result->toDomain() : null;
    }
}
