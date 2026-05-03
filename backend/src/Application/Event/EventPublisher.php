<?php

declare(strict_types=1);

namespace App\Application\Event;

use App\Domain\Event\DomainEvent;

interface EventPublisher
{
    public function publish(DomainEvent $event): void;
}
