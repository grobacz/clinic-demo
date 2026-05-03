<?php

declare(strict_types=1);

namespace App\Application\Command;

final readonly class BookAppointmentCommand
{
    public function __construct(
        public string $physicianId,
        public string $slotId,
        public string $patientName,
        public string $patientEmail,
        public string $idempotencyKey,
        public int $expectedVersion
    ) {
    }
}
