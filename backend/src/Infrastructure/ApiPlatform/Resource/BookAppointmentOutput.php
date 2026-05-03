<?php

declare(strict_types=1);

namespace App\Infrastructure\ApiPlatform\Resource;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;

#[ApiResource(
    shortName: 'BookAppointmentOutput',
    description: 'Result of a booking attempt, including error details and current version on conflict.',
    operations: [],
    graphQlOperations: []
)]
final class BookAppointmentOutput
{
    public function __construct(
        #[ApiProperty(description: 'Whether the booking succeeded.')]
        public bool $success,
        #[ApiProperty(description: 'The created appointment ID on success, null otherwise.')]
        public ?string $appointmentId = null,
        #[ApiProperty(description: 'Patient name on success.')]
        public ?string $patientName = null,
        #[ApiProperty(description: 'Patient email on success.')]
        public ?string $patientEmail = null,
        #[ApiProperty(description: 'Slot ID that was booked.')]
        public ?string $slotId = null,
        #[ApiProperty(description: 'Error message when booking failed.')]
        public ?string $error = null,
        #[ApiProperty(description: 'Current slot version for retry after optimistic lock conflict.')]
        public ?int $currentVersion = null,
    ) {
    }

    public static function success(
        string $appointmentId,
        string $patientName,
        string $patientEmail,
        string $slotId,
    ): self {
        return new self(
            success: true,
            appointmentId: $appointmentId,
            patientName: $patientName,
            patientEmail: $patientEmail,
            slotId: $slotId,
        );
    }

    public static function failure(string $error, ?int $currentVersion = null): self
    {
        return new self(
            success: false,
            error: $error,
            currentVersion: $currentVersion,
        );
    }
}
