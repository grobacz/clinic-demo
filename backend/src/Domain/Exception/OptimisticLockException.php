<?php

declare(strict_types=1);

namespace App\Domain\Exception;

final class OptimisticLockException extends \DomainException
{
    public static function versionMismatch(): self
    {
        return new self('Slot was modified by another transaction. Please retry.');
    }
}
