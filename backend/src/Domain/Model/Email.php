<?php

declare(strict_types=1);

namespace App\Domain\Model;

use App\Domain\Exception\InvalidEmailException;

final readonly class Email
{
    public function __construct(
        private string $address
    ) {
        if (!filter_var($this->address, FILTER_VALIDATE_EMAIL)) {
            throw InvalidEmailException::forAddress($this->address);
        }
    }

    public function address(): string
    {
        return $this->address;
    }

    public function equals(self $other): bool
    {
        return strtolower($this->address) === strtolower($other->address);
    }

    public function __toString(): string
    {
        return $this->address;
    }
}
