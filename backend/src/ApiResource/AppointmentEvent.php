<?php

declare(strict_types=1);

namespace App\ApiResource;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GraphQl\QueryCollection;
use App\Infrastructure\ApiPlatform\Provider\AppointmentEventsProvider;
use App\Infrastructure\Persistence\Doctrine\Entity\DoctrineAppointmentEvent;

#[ApiResource(
    shortName: 'AppointmentEvent',
    operations: [],
    graphQlOperations: [
        new QueryCollection(
            provider: AppointmentEventsProvider::class,
            output: DoctrineAppointmentEvent::class,
            args: [
                'appointmentId' => ['type' => 'String!'],
                'from' => ['type' => 'String'],
                'to' => ['type' => 'String'],
            ]
        ),
    ]
)]
final class AppointmentEvent
{
}
