<?php

declare(strict_types=1);

namespace App\Application\Handler;

use App\Application\Query\GetAppointmentEventsQuery;
use App\Domain\Model\AppointmentId;
use App\Domain\Repository\EventStore;

final class GetAppointmentEventsHandler
{
    public function __construct(
        private EventStore $eventStore
    ) {
    }

    public function __invoke(GetAppointmentEventsQuery $query): array
    {
        return $this->eventStore->streamFor(
            AppointmentId::fromString($query->appointmentId),
            $query->from,
            $query->to
        );
    }
}
