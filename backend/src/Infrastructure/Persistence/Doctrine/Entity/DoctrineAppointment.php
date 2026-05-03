<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Entity;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GraphQl\Query;
use ApiPlatform\Metadata\GraphQl\QueryCollection;
use App\Domain\Model\Appointment as DomainAppointment;
use App\Domain\Model\AppointmentId;
use App\Domain\Model\Email;
use App\Domain\Model\Patient;
use App\Domain\Model\SlotId;
use Doctrine\ORM\Mapping as ORM;

#[ApiResource(
    graphQlOperations: [
        new Query(),
        new QueryCollection(),
    ]
)]
#[ORM\Entity]
#[ORM\Table(name: 'appointment')]
#[ORM\Index(columns: ['idempotency_key'], name: 'idx_appointment_idempotency')]
#[ORM\Index(columns: ['slot_id'], name: 'idx_appointment_slot')]
class DoctrineAppointment
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    #[ApiProperty(identifier: true)]
    public string $id;

    #[ORM\Column(type: 'uuid')]
    #[ApiProperty(readable: true)]
    public string $slotId;

    #[ORM\Column(type: 'string', length: 255)]
    #[ApiProperty(readable: true)]
    public string $patientName;

    #[ORM\Column(type: 'string', length: 255)]
    #[ApiProperty(readable: true)]
    public string $patientEmail;

    #[ORM\Column(type: 'string', length: 255, unique: true)]
    public string $idempotencyKey;

    #[ORM\Column(type: 'datetimetz_immutable')]
    #[ApiProperty(readable: true)]
    public \DateTimeImmutable $createdAt;

    public function __construct(
        string $id,
        string $slotId,
        string $patientName,
        string $patientEmail,
        string $idempotencyKey,
        \DateTimeImmutable $createdAt
    ) {
        $this->id = $id;
        $this->slotId = $slotId;
        $this->patientName = $patientName;
        $this->patientEmail = $patientEmail;
        $this->idempotencyKey = $idempotencyKey;
        $this->createdAt = $createdAt;
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getSlotId(): string
    {
        return $this->slotId;
    }

    public function getPatientName(): string
    {
        return $this->patientName;
    }

    public function getPatientEmail(): string
    {
        return $this->patientEmail;
    }

    public function getIdempotencyKey(): string
    {
        return $this->idempotencyKey;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function toDomain(): DomainAppointment
    {
        return new DomainAppointment(
            AppointmentId::fromString($this->id),
            SlotId::fromString($this->slotId),
            new Patient($this->patientName, new Email($this->patientEmail)),
            $this->idempotencyKey,
            $this->createdAt
        );
    }

    public static function fromDomain(DomainAppointment $appointment): self
    {
        return new self(
            $appointment->id()->toString(),
            $appointment->slotId()->toString(),
            $appointment->patient()->name(),
            $appointment->patient()->email()->address(),
            $appointment->idempotencyKey(),
            $appointment->createdAt()
        );
    }
}
