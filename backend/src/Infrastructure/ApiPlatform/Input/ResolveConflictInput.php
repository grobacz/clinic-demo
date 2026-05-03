<?php

declare(strict_types=1);

namespace App\Infrastructure\ApiPlatform\Input;

final class ResolveConflictInput
{
    public function __construct(
        public string $conflictId
    ) {
    }
}
