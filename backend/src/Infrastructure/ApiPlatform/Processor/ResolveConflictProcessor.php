<?php

declare(strict_types=1);

namespace App\Infrastructure\ApiPlatform\Processor;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Application\Command\ResolveConflictCommand;
use App\Application\Handler\ResolveConflictHandler;
use App\Domain\Model\ConflictId;
use App\Infrastructure\ApiPlatform\Input\ResolveConflictInput;
use App\Infrastructure\Persistence\Doctrine\Entity\DoctrineConflict;
use App\Infrastructure\Persistence\Doctrine\Repository\ConflictRepository;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * @implements ProcessorInterface<ResolveConflictInput, DoctrineConflict>
 */
final class ResolveConflictProcessor implements ProcessorInterface
{
    public function __construct(
        private ResolveConflictHandler $handler,
        private ConflictRepository $conflictRepository
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): DoctrineConflict
    {
        /** @var ResolveConflictInput $data */
        $conflict = $this->conflictRepository->find(
            ConflictId::fromString($data->conflictId)
        );

        if ($conflict === null) {
            throw new NotFoundHttpException('Conflict not found.');
        }

        ($this->handler)(new ResolveConflictCommand($data->conflictId));

        $refreshed = $this->conflictRepository->find(
            ConflictId::fromString($data->conflictId)
        );

        if ($refreshed === null) {
            throw new NotFoundHttpException('Conflict not found after resolution.');
        }

        return DoctrineConflict::fromDomain($refreshed);
    }
}
