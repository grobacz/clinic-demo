<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Repository;

use App\Domain\Model\AppointmentSlot;
use App\Domain\Model\PhysicianId;
use App\Domain\Model\SlotId;
use App\Domain\Model\Version;
use App\Domain\Repository\AppointmentSlotRepository as AppointmentSlotRepositoryInterface;
use App\Infrastructure\Persistence\Doctrine\Entity\DoctrineAppointmentSlot;
use Doctrine\ORM\EntityManagerInterface;

final class AppointmentSlotRepository implements AppointmentSlotRepositoryInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager
    ) {
    }

    public function save(AppointmentSlot $slot): void
    {
        $doctrineSlot = DoctrineAppointmentSlot::fromDomain($slot);
        $this->entityManager->persist($doctrineSlot);
        $this->entityManager->flush();
    }

    public function find(SlotId $id): ?AppointmentSlot
    {
        $doctrineSlot = $this->entityManager->find(DoctrineAppointmentSlot::class, $id->toString());

        return $doctrineSlot instanceof DoctrineAppointmentSlot ? $doctrineSlot->toDomain() : null;
    }

    public function findByPhysicianAndRange(PhysicianId $physicianId, \DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        $qb = $this->entityManager->createQueryBuilder();
        $qb->select('s')
            ->from(DoctrineAppointmentSlot::class, 's')
            ->where('s.physicianId = :physicianId')
            ->andWhere('s.startTime >= :from')
            ->andWhere('s.startTime < :to')
            ->setParameter('physicianId', $physicianId->toString())
            ->setParameter('from', $from)
            ->setParameter('to', $to)
            ->orderBy('s.startTime', 'ASC');

        $results = $qb->getQuery()->getResult();

        $slots = [];
        if (is_array($results)) {
            foreach ($results as $s) {
                if ($s instanceof DoctrineAppointmentSlot) {
                    $slots[] = $s->toDomain();
                }
            }
        }

        return $slots;
    }

    public function updateStatusWithVersion(SlotId $id, Version $expectedVersion, string $newStatus): bool
    {
        $qb = $this->entityManager->createQueryBuilder();
        $qb->update(DoctrineAppointmentSlot::class, 's')
            ->set('s.status', ':status')
            ->set('s.version', 's.version + 1')
            ->where('s.id = :id')
            ->andWhere('s.version = :version')
            ->setParameter('id', $id->toString())
            ->setParameter('version', $expectedVersion->value())
            ->setParameter('status', $newStatus);

        $affectedRows = $qb->getQuery()->execute();

        if ($affectedRows > 0) {
            $this->entityManager->clear();
        }

        return $affectedRows > 0;
    }
}
