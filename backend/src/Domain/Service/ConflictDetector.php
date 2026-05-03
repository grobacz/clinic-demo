<?php

declare(strict_types=1);

namespace App\Domain\Service;

use App\Domain\Model\Appointment;
use App\Domain\Model\Conflict;

interface ConflictDetector
{
    /**
     * @return Conflict[]
     */
    public function detectFor(Appointment $newAppointment): array;
}
