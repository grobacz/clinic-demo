<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Repository;

use App\Domain\Model\Physician;
use App\Domain\Model\PhysicianId;
use App\Domain\Repository\PhysicianRepository as PhysicianRepositoryInterface;
use App\Infrastructure\Persistence\Doctrine\Entity\DoctrinePhysician;
use Doctrine\ORM\EntityManagerInterface;

final class PhysicianRepository implements PhysicianRepositoryInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager
    ) {
    }

    public function save(Physician $physician): void
    {
        $doctrinePhysician = DoctrinePhysician::fromDomain($physician);
        $this->entityManager->persist($doctrinePhysician);
        $this->entityManager->flush();
    }

    public function find(PhysicianId $id): ?Physician
    {
        $doctrinePhysician = $this->entityManager->find(DoctrinePhysician::class, $id->toString());

        return $doctrinePhysician instanceof DoctrinePhysician ? $doctrinePhysician->toDomain() : null;
    }

    public function findAll(): array
    {
        $qb = $this->entityManager->createQueryBuilder();
        $qb->select('p')
            ->from(DoctrinePhysician::class, 'p');

        $results = $qb->getQuery()->getResult();

        $physicians = [];
        if (is_array($results)) {
            foreach ($results as $p) {
                if ($p instanceof DoctrinePhysician) {
                    $physicians[] = $p->toDomain();
                }
            }
        }

        return $physicians;
    }
}
