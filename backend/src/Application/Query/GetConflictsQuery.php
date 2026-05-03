<?php

declare(strict_types=1);

namespace App\Application\Query;

final readonly class GetConflictsQuery
{
    public function __construct(
        public ?string $physicianId = null,
        public ?string $status = null
    ) {
    }
}
