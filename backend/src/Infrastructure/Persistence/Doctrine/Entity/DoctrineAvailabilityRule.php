<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Entity;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GraphQl\Query;
use ApiPlatform\Metadata\GraphQl\QueryCollection;
use App\Domain\Model\AvailabilityRule as DomainAvailabilityRule;
use App\Domain\Model\PhysicianId;
use Doctrine\ORM\Mapping as ORM;

#[ApiResource(
    graphQlOperations: [
        new Query(),
        new QueryCollection(),
    ]
)]
#[ORM\Entity]
#[ORM\Table(name: 'availability_rule')]
class DoctrineAvailabilityRule
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private string $id;

    #[ORM\Column(type: 'uuid')]
    private string $physicianId;

    #[ORM\Column(type: 'integer')]
    private int $dayOfWeek;

    #[ORM\Column(type: 'string', length: 5)]
    private string $startTime;

    #[ORM\Column(type: 'string', length: 5)]
    private string $endTime;

    #[ORM\Column(type: 'datetimetz_immutable')]
    private \DateTimeImmutable $validFrom;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    private ?\DateTimeImmutable $validTo;

    public function __construct(
        string $id,
        string $physicianId,
        int $dayOfWeek,
        string $startTime,
        string $endTime,
        \DateTimeImmutable $validFrom,
        ?\DateTimeImmutable $validTo = null
    ) {
        $this->id = $id;
        $this->physicianId = $physicianId;
        $this->dayOfWeek = $dayOfWeek;
        $this->startTime = $startTime;
        $this->endTime = $endTime;
        $this->validFrom = $validFrom;
        $this->validTo = $validTo;
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getPhysicianId(): string
    {
        return $this->physicianId;
    }

    public function getDayOfWeek(): int
    {
        return $this->dayOfWeek;
    }

    public function getStartTime(): string
    {
        return $this->startTime;
    }

    public function getEndTime(): string
    {
        return $this->endTime;
    }

    public function getValidFrom(): \DateTimeImmutable
    {
        return $this->validFrom;
    }

    public function getValidTo(): ?\DateTimeImmutable
    {
        return $this->validTo;
    }

    public function toDomain(): DomainAvailabilityRule
    {
        return new DomainAvailabilityRule(
            $this->id,
            PhysicianId::fromString($this->physicianId),
            $this->dayOfWeek,
            $this->startTime,
            $this->endTime,
            $this->validFrom,
            $this->validTo
        );
    }

    public static function fromDomain(DomainAvailabilityRule $rule): self
    {
        return new self(
            $rule->id(),
            $rule->physicianId()->toString(),
            $rule->dayOfWeek(),
            $rule->startTime(),
            $rule->endTime(),
            $rule->validFrom(),
            $rule->validTo()
        );
    }
}
