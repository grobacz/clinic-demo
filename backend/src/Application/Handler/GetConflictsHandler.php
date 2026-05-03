<?php

declare(strict_types=1);

namespace App\Application\Handler;

use App\Application\Query\GetConflictsQuery;
use App\Domain\Model\Conflict;
use App\Domain\Model\PhysicianId;
use App\Domain\Repository\ConflictRepository;

final class GetConflictsHandler
{
    public function __construct(
        private ConflictRepository $conflictRepository
    ) {
    }

    /**
     * @return Conflict[]
     */
    public function __invoke(GetConflictsQuery $query): array
    {
        if ($query->physicianId === null) {
            return [];
        }

        return $this->conflictRepository->findByPhysicianAndStatus(
            PhysicianId::fromString($query->physicianId),
            $query->status ?? 'open'
        );
    }
}
