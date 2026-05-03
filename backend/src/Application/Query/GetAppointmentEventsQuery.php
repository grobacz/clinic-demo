<?php

declare(strict_types=1);

namespace App\Application\Query;

final readonly class GetAppointmentEventsQuery
{
    public function __construct(
        public string $appointmentId,
        public ?\DateTimeImmutable $from = null,
        public ?\DateTimeImmutable $to = null
    ) {
    }
}
