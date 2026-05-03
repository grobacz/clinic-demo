<?php

declare(strict_types=1);

namespace App\ApiResource;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GraphQl\DeleteMutation;
use ApiPlatform\Metadata\GraphQl\Mutation;
use ApiPlatform\Metadata\GraphQl\Query;
use App\Infrastructure\ApiPlatform\Input\BookAppointmentInput;
use App\Infrastructure\ApiPlatform\Input\CancelAppointmentInput;
use App\Infrastructure\ApiPlatform\Processor\BookAppointmentProcessor;
use App\Infrastructure\ApiPlatform\Processor\CancelAppointmentProcessor;
use App\Infrastructure\ApiPlatform\Provider\AppointmentProvider;
use App\Infrastructure\ApiPlatform\Resource\BookAppointmentOutput;

#[ApiResource(
    shortName: 'Appointment',
    operations: [],
    graphQlOperations: [
        new Query(
            provider: AppointmentProvider::class,
        ),
        new Mutation(
            name: 'book',
            input: BookAppointmentInput::class,
            processor: BookAppointmentProcessor::class,
            output: BookAppointmentOutput::class,
            read: false
        ),
        new DeleteMutation(
            name: 'cancel',
            input: CancelAppointmentInput::class,
            processor: CancelAppointmentProcessor::class,
            output: BookAppointmentOutput::class,
            read: false
        ),
    ]
)]
final class Appointment
{
}
