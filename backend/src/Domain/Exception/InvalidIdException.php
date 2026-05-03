<?php

declare(strict_types=1);

namespace App\Domain\Exception;

final class InvalidIdException extends \DomainException
{
    public static function invalidUuid(string $value): self
    {
        return new self(sprintf('"%s" is not a valid UUID.', $value));
    }
}
