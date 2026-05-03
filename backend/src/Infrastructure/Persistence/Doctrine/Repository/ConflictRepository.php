<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Repository;

use App\Domain\Model\AppointmentId;
use App\Domain\Model\Conflict;
use App\Domain\Model\ConflictId;
use App\Domain\Model\PhysicianId;
use App\Domain\Repository\ConflictRepository as ConflictRepositoryInterface;
use App\Infrastructure\Persistence\Doctrine\Entity\DoctrineConflict;
use Doctrine\ORM\EntityManagerInterface;

final class ConflictRepository implements ConflictRepositoryInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager
    ) {
    }

    public function save(Conflict $conflict): void
    {
        $doctrineConflict = DoctrineConflict::fromDomain($conflict);
        $this->entityManager->persist($doctrineConflict);
        $this->entityManager->flush();
    }

    public function find(ConflictId $id): ?Conflict
    {
        $doctrineConflict = $this->entityManager->find(DoctrineConflict::class, $id->toString());

        return $doctrineConflict instanceof DoctrineConflict ? $doctrineConflict->toDomain() : null;
    }

    public function findByPhysicianAndStatus(PhysicianId $physicianId, string $status): array
    {
        $qb = $this->entityManager->createQueryBuilder();
        $qb->select('c')
            ->from(DoctrineConflict::class, 'c')
            ->where('c.physicianId = :physicianId')
            ->andWhere('c.status = :status')
            ->setParameter('physicianId', $physicianId->toString())
            ->setParameter('status', $status);

        $results = $qb->getQuery()->getResult();

        $conflicts = [];
        if (is_array($results)) {
            foreach ($results as $c) {
                if ($c instanceof DoctrineConflict) {
                    $conflicts[] = $c->toDomain();
                }
            }
        }

        return $conflicts;
    }

    public function existsBetween(AppointmentId $appointmentIdA, AppointmentId $appointmentIdB): bool
    {
        $qb = $this->entityManager->createQueryBuilder();
        $qb->select('COUNT(c.id)')
            ->from(DoctrineConflict::class, 'c')
            ->where(
                $qb->expr()->orX(
                    $qb->expr()->andX(
                        'c.appointmentIdA = :idA',
                        'c.appointmentIdB = :idB'
                    ),
                    $qb->expr()->andX(
                        'c.appointmentIdA = :idB',
                        'c.appointmentIdB = :idA'
                    )
                )
            )
            ->setParameter('idA', $appointmentIdA->toString())
            ->setParameter('idB', $appointmentIdB->toString());

        $count = (int) $qb->getQuery()->getSingleScalarResult();

        return $count > 0;
    }
}
