<?php

declare(strict_types=1);

namespace App\Infrastructure\ApiPlatform\Input;

final class CancelAppointmentInput
{
    public function __construct(
        public string $appointmentId
    ) {
    }
}
