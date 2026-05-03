<?php

declare(strict_types=1);

namespace App\Domain\Model;

use App\Domain\Exception\InvalidIdException;
use Symfony\Component\Uid\Uuid;

final readonly class AppointmentId
{
    private Uuid $value;

    private function __construct(Uuid $value)
    {
        $this->value = $value;
    }

    public static function generate(): self
    {
        return new self(Uuid::v4());
    }

    public static function fromString(string $value): self
    {
        if (!Uuid::isValid($value)) {
            throw InvalidIdException::invalidUuid($value);
        }

        return new self(Uuid::fromString($value));
    }

    public function toString(): string
    {
        return $this->value->toRfc4122();
    }

    public function equals(self $other): bool
    {
        return $this->value->equals($other->value);
    }

    public function __toString(): string
    {
        return $this->toString();
    }
}
