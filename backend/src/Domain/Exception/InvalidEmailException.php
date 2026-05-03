<?php

declare(strict_types=1);

namespace App\Domain\Exception;

final class InvalidEmailException extends \DomainException
{
    public static function forAddress(string $address): self
    {
        return new self(sprintf('"%s" is not a valid email address.', $address));
    }
}
