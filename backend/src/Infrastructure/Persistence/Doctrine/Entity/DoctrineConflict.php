<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Entity;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GraphQl\Mutation;
use ApiPlatform\Metadata\GraphQl\Query;
use ApiPlatform\Metadata\GraphQl\QueryCollection;
use App\Domain\Model\AppointmentId;
use App\Domain\Model\Conflict as DomainConflict;
use App\Domain\Model\ConflictId;
use App\Infrastructure\ApiPlatform\Input\ResolveConflictInput;
use App\Infrastructure\ApiPlatform\Processor\ResolveConflictProcessor;
use Doctrine\ORM\Mapping as ORM;

#[ApiResource(
    operations: [],
    graphQlOperations: [
        new Query(),
        new QueryCollection(),
        new Mutation(
            name: 'resolve',
            input: ResolveConflictInput::class,
            processor: ResolveConflictProcessor::class,
            read: false
        ),
    ]
)]
#[ORM\Entity]
#[ORM\Table(name: 'conflict')]
#[ORM\Index(columns: ['physicianId'], name: 'idx_conflict_physician')]
#[ORM\Index(columns: ['status'], name: 'idx_conflict_status')]
class DoctrineConflict
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    #[ApiProperty(identifier: true)]
    public string $id;

    #[ORM\Column(type: 'uuid')]
    #[ApiProperty(readable: true)]
    public string $physicianId;

    #[ORM\Column(type: 'uuid')]
    #[ApiProperty(readable: true)]
    public string $appointmentIdA;

    #[ORM\Column(type: 'uuid')]
    #[ApiProperty(readable: true)]
    public string $appointmentIdB;

    #[ORM\Column(type: 'datetimetz_immutable')]
    #[ApiProperty(readable: true)]
    public \DateTimeImmutable $detectedAt;

    #[ORM\Column(type: 'string', length: 20)]
    #[ApiProperty(readable: true)]
    public string $status;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    #[ApiProperty(readable: true)]
    public ?\DateTimeImmutable $resolvedAt;

    public function __construct(
        string $id,
        string $physicianId,
        string $appointmentIdA,
        string $appointmentIdB,
        \DateTimeImmutable $detectedAt,
        string $status = 'open',
        ?\DateTimeImmutable $resolvedAt = null
    ) {
        $this->id = $id;
        $this->physicianId = $physicianId;
        $this->appointmentIdA = $appointmentIdA;
        $this->appointmentIdB = $appointmentIdB;
        $this->detectedAt = $detectedAt;
        $this->status = $status;
        $this->resolvedAt = $resolvedAt;
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getPhysicianId(): string
    {
        return $this->physicianId;
    }

    public function getAppointmentIdA(): string
    {
        return $this->appointmentIdA;
    }

    public function getAppointmentIdB(): string
    {
        return $this->appointmentIdB;
    }

    public function getDetectedAt(): \DateTimeImmutable
    {
        return $this->detectedAt;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function getResolvedAt(): ?\DateTimeImmutable
    {
        return $this->resolvedAt;
    }

    public function toDomain(): DomainConflict
    {
        return new DomainConflict(
            ConflictId::fromString($this->id),
            \App\Domain\Model\PhysicianId::fromString($this->physicianId),
            AppointmentId::fromString($this->appointmentIdA),
            AppointmentId::fromString($this->appointmentIdB),
            $this->detectedAt,
            $this->status,
            $this->resolvedAt
        );
    }

    public static function fromDomain(DomainConflict $conflict): self
    {
        return new self(
            $conflict->id()->toString(),
            $conflict->physicianId()->toString(),
            $conflict->appointmentIdA()->toString(),
            $conflict->appointmentIdB()->toString(),
            $conflict->detectedAt(),
            $conflict->status(),
            $conflict->resolvedAt()
        );
    }
}
