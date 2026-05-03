<?php

declare(strict_types=1);

namespace App\Domain\Model;

final class Physician
{
    public function __construct(
        private PhysicianId $id,
        private string $name,
        private string $timezone = 'UTC'
    ) {
        if (trim($this->name) === '') {
            throw new \DomainException('Physician name cannot be empty.');
        }

        if (!in_array($this->timezone, timezone_identifiers_list(), true)) {
            throw new \DomainException(sprintf('"%s" is not a valid timezone.', $this->timezone));
        }
    }

    public function id(): PhysicianId
    {
        return $this->id;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function timezone(): string
    {
        return $this->timezone;
    }
}
