<?php

declare(strict_types=1);

namespace App\Infrastructure\ApiPlatform\Input;

final class BookAppointmentInput
{
    public function __construct(
        public string $physicianId,
        public string $slotId,
        public string $patientName,
        public string $patientEmail,
        public string $idempotencyKey,
        public int $expectedVersion,
        public ?string $id = null
    ) {
    }
}
