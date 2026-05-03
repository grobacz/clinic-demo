<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Entity;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GraphQl\Query;
use ApiPlatform\Metadata\GraphQl\QueryCollection;
use App\Domain\Model\AppointmentSlot as DomainAppointmentSlot;
use App\Domain\Model\PhysicianId;
use App\Domain\Model\SlotId;
use App\Domain\Model\SlotStatus;
use App\Domain\Model\TimeRange;
use App\Domain\Model\Version;
use Doctrine\ORM\Mapping as ORM;

#[ApiResource(
    operations: [],
    graphQlOperations: [
        new Query(),
        new QueryCollection(),
    ]
)]
#[ORM\Entity]
#[ORM\Table(name: 'appointment_slot')]
#[ORM\Index(columns: ['physician_id', 'start_time'], name: 'idx_slot_physician_time')]
class DoctrineAppointmentSlot
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    #[ApiProperty(identifier: true)]
    public string $id;

    #[ORM\Column(type: 'uuid')]
    #[ApiProperty(readable: true)]
    public string $physicianId;

    #[ORM\Column(type: 'datetimetz_immutable')]
    #[ApiProperty(readable: true)]
    public \DateTimeImmutable $startTime;

    #[ORM\Column(type: 'datetimetz_immutable')]
    #[ApiProperty(readable: true)]
    public \DateTimeImmutable $endTime;

    #[ORM\Column(type: 'integer')]
    #[ApiProperty(readable: true)]
    public int $version;

    #[ORM\Column(type: 'string', length: 20)]
    #[ApiProperty(readable: true)]
    public string $status;

    public function __construct(
        string $id,
        string $physicianId,
        \DateTimeImmutable $startTime,
        \DateTimeImmutable $endTime,
        int $version,
        string $status
    ) {
        $this->id = $id;
        $this->physicianId = $physicianId;
        $this->startTime = $startTime;
        $this->endTime = $endTime;
        $this->version = $version;
        $this->status = $status;
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getPhysicianId(): string
    {
        return $this->physicianId;
    }

    public function getStartTime(): \DateTimeImmutable
    {
        return $this->startTime;
    }

    public function getEndTime(): \DateTimeImmutable
    {
        return $this->endTime;
    }

    public function getVersion(): int
    {
        return $this->version;
    }

    public function setVersion(int $version): void
    {
        $this->version = $version;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function setStatus(string $status): void
    {
        $this->status = $status;
    }

    public function isFree(): bool
    {
        return $this->status === 'free';
    }

    public function toDomain(): DomainAppointmentSlot
    {
        return new DomainAppointmentSlot(
            SlotId::fromString($this->id),
            PhysicianId::fromString($this->physicianId),
            new TimeRange($this->startTime, $this->endTime),
            new Version($this->version),
            SlotStatus::from($this->status)
        );
    }

    public static function fromDomain(DomainAppointmentSlot $slot): self
    {
        return new self(
            $slot->id()->toString(),
            $slot->physicianId()->toString(),
            $slot->timeRange()->start(),
            $slot->timeRange()->end(),
            $slot->version()->value(),
            $slot->status()->value
        );
    }
}
