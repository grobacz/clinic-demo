<?php

declare(strict_types=1);

namespace App\Domain\Repository;

use App\Application\Dto\BookingResult;

interface IdempotencyStore
{
    public function getResult(string $key): ?BookingResult;

    public function storeResult(string $key, BookingResult $result, int $ttlSeconds = 86400): void;
}
