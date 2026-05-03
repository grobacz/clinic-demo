<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Entity;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GraphQl\Query;
use ApiPlatform\Metadata\GraphQl\QueryCollection;
use App\Domain\Model\AvailabilityException as DomainAvailabilityException;
use App\Domain\Model\PhysicianId;
use Doctrine\ORM\Mapping as ORM;

#[ApiResource(
    graphQlOperations: [
        new Query(),
        new QueryCollection(),
    ]
)]
#[ORM\Entity]
#[ORM\Table(name: 'availability_exception')]
class DoctrineAvailabilityException
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private string $id;

    #[ORM\Column(type: 'uuid')]
    private string $physicianId;

    #[ORM\Column(type: 'date_immutable')]
    private \DateTimeImmutable $date;

    #[ORM\Column(type: 'boolean')]
    private bool $isAvailable;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private ?string $reason;

    public function __construct(
        string $id,
        string $physicianId,
        \DateTimeImmutable $date,
        bool $isAvailable,
        ?string $reason = null
    ) {
        $this->id = $id;
        $this->physicianId = $physicianId;
        $this->date = $date;
        $this->isAvailable = $isAvailable;
        $this->reason = $reason;
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getPhysicianId(): string
    {
        return $this->physicianId;
    }

    public function getDate(): \DateTimeImmutable
    {
        return $this->date;
    }

    public function isAvailable(): bool
    {
        return $this->isAvailable;
    }

    public function getReason(): ?string
    {
        return $this->reason;
    }

    public function toDomain(): DomainAvailabilityException
    {
        return new DomainAvailabilityException(
            $this->id,
            PhysicianId::fromString($this->physicianId),
            $this->date,
            $this->isAvailable,
            $this->reason
        );
    }

    public static function fromDomain(DomainAvailabilityException $exception): self
    {
        return new self(
            $exception->id(),
            $exception->physicianId()->toString(),
            $exception->date(),
            $exception->isAvailable(),
            $exception->reason()
        );
    }
}
