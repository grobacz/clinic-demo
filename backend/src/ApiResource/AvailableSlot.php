<?php

declare(strict_types=1);

namespace App\ApiResource;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GraphQl\QueryCollection;
use App\Infrastructure\ApiPlatform\Provider\AvailableSlotsProvider;
use App\Infrastructure\Persistence\Doctrine\Entity\DoctrineAppointmentSlot;

#[ApiResource(
    shortName: 'AvailableSlot',
    operations: [],
    graphQlOperations: [
        new QueryCollection(
            provider: AvailableSlotsProvider::class,
            output: DoctrineAppointmentSlot::class,
            args: [
                'physicianId' => ['type' => 'String!'],
                'from' => ['type' => 'String!'],
                'to' => ['type' => 'String!'],
            ]
        ),
    ]
)]
final class AvailableSlot
{
}
