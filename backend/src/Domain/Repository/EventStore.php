<?php

declare(strict_types=1);

namespace App\Domain\Repository;

use App\Domain\Event\DomainEvent;
use App\Domain\Model\AppointmentId;

interface EventStore
{
    public function append(DomainEvent $event): void;

    public function streamFor(AppointmentId $appointmentId, ?\DateTimeImmutable $from = null, ?\DateTimeImmutable $to = null): array;
}
