<?php

declare(strict_types=1);

namespace App\Application\Query;

final readonly class FindAvailableSlotsQuery
{
    public function __construct(
        public string $physicianId,
        public \DateTimeImmutable $from,
        public \DateTimeImmutable $to
    ) {
    }
}
