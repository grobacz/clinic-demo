<?php

declare(strict_types=1);

namespace App\ApiResource;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GraphQl\QueryCollection;
use App\Infrastructure\ApiPlatform\Provider\ConflictsProvider;
use App\Infrastructure\Persistence\Doctrine\Entity\DoctrineConflict;

#[ApiResource(
    shortName: 'Conflict',
    operations: [],
    graphQlOperations: [
        new QueryCollection(
            provider: ConflictsProvider::class,
            output: DoctrineConflict::class,
            args: [
                'physicianId' => ['type' => 'String!'],
                'status' => ['type' => 'String'],
            ]
        ),
    ]
)]
final class Conflict
{
}
