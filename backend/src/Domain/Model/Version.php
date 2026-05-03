<?php

declare(strict_types=1);

namespace App\Domain\Model;

final readonly class Version
{
    public function __construct(
        private int $value
    ) {
        if ($this->value < 1) {
            throw new \DomainException('Version must be at least 1.');
        }
    }

    public function value(): int
    {
        return $this->value;
    }

    public function next(): self
    {
        return new self($this->value + 1);
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }
}
