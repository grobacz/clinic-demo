<?php

declare(strict_types=1);

namespace App\Domain\Model;

final readonly class Patient
{
    public function __construct(
        private string $name,
        private Email $email
    ) {
        if (trim($this->name) === '') {
            throw new \DomainException('Patient name cannot be empty.');
        }
    }

    public function name(): string
    {
        return $this->name;
    }

    public function email(): Email
    {
        return $this->email;
    }
}
