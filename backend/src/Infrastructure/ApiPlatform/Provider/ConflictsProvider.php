<?php

declare(strict_types=1);

namespace App\Infrastructure\ApiPlatform\Provider;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Application\Handler\GetConflictsHandler;
use App\Application\Query\GetConflictsQuery;
use App\Infrastructure\Persistence\Doctrine\Entity\DoctrineConflict;

/**
 * @implements ProviderInterface<DoctrineConflict>
 */
final class ConflictsProvider implements ProviderInterface
{
    public function __construct(
        private GetConflictsHandler $getConflictsHandler
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        /** @var array{physicianId?: mixed, status?: mixed} $args */
        $args = $context['graphql_args'] ?? [];
        $physicianId = $args['physicianId'] ?? null;
        $status = $args['status'] ?? 'open';

        if (!is_string($physicianId)) {
            throw new \InvalidArgumentException('Missing required argument: physicianId');
        }

        $statusString = is_string($status) ? $status : 'open';
        $query = new GetConflictsQuery($physicianId, $statusString);
        $conflicts = ($this->getConflictsHandler)($query);

        return array_map(
            static fn ($domainConflict) => DoctrineConflict::fromDomain($domainConflict),
            $conflicts
        );
    }
}
