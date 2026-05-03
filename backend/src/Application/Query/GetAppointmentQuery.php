<?php

declare(strict_types=1);

namespace App\Application\Query;

final readonly class GetAppointmentQuery
{
    public function __construct(
        public string $appointmentId
    ) {
    }
}
