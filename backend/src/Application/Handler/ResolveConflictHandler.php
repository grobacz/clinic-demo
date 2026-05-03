<?php

declare(strict_types=1);

namespace App\Application\Handler;

use App\Application\Command\ResolveConflictCommand;
use App\Domain\Model\ConflictId;
use App\Domain\Repository\ConflictRepository;

final class ResolveConflictHandler
{
    public function __construct(
        private ConflictRepository $conflictRepository
    ) {
    }

    public function __invoke(ResolveConflictCommand $command): void
    {
        $conflict = $this->conflictRepository->find(ConflictId::fromString($command->conflictId));
        if ($conflict === null) {
            throw new \DomainException('Conflict not found.');
        }

        $conflict->resolve();
        $this->conflictRepository->save($conflict);
    }
}
