<?php

declare(strict_types=1);

namespace App\Infrastructure\Redis;

use App\Application\Event\EventPublisher;
use App\Domain\Event\AppointmentBooked;
use App\Domain\Event\AppointmentCancelled;
use App\Domain\Event\ConflictDetected;
use App\Domain\Event\DomainEvent;
use App\Domain\Event\SlotVersionIncremented;
use Redis;

final class RedisEventPublisher implements EventPublisher
{
    public function __construct(
        private Redis $redis
    ) {
    }

    public function publish(DomainEvent $event): void
    {
        $payload = match (true) {
            $event instanceof AppointmentBooked => [
                'type' => 'SLOT_BOOKED',
                'payload' => [
                    'slotId' => $event->appointment()->slotId()->toString(),
                    'appointmentId' => $event->appointment()->id()->toString(),
                    'patientName' => $event->appointment()->patient()->name(),
                    'version' => $event->slotVersion()->value(),
                ],
            ],
            $event instanceof AppointmentCancelled => [
                'type' => 'SLOT_CANCELLED',
                'payload' => [
                    'slotId' => $event->appointmentId()->toString(),
                    'appointmentId' => $event->appointmentId()->toString(),
                    'version' => $event->slotVersion()->value(),
                ],
            ],
            $event instanceof ConflictDetected => [
                'type' => 'CONFLICT_DETECTED',
                'payload' => [
                    'conflictId' => $event->conflict()->id()->toString(),
                    'appointmentIdA' => $event->conflict()->appointmentIdA()->toString(),
                    'appointmentIdB' => $event->conflict()->appointmentIdB()->toString(),
                ],
            ],
            $event instanceof SlotVersionIncremented => [
                'type' => 'SLOT_VERSION_INCREMENTED',
                'payload' => [
                    'slotId' => $event->slotId()->toString(),
                    'newVersion' => $event->newVersion()->value(),
                ],
            ],
            default => [
                'type' => 'UNKNOWN',
                'payload' => [],
            ],
        };

        $channel = $this->resolveChannel($event);
        $encoded = json_encode($payload);

        if ($encoded !== false) {
            $this->redis->publish($channel, $encoded);
        }
    }

    private function resolveChannel(DomainEvent $event): string
    {
        $physicianId = match (true) {
            $event instanceof AppointmentBooked => $event->physicianId()->toString(),
            $event instanceof AppointmentCancelled => $event->physicianId()->toString(),
            $event instanceof ConflictDetected => $event->physicianId()->toString(),
            $event instanceof SlotVersionIncremented => $event->physicianId()->toString(),
            default => null,
        };

        return $physicianId !== null ? sprintf('physician:%s:events', $physicianId) : 'events';
    }
}
