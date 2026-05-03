<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Entity;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GraphQl\Query;
use ApiPlatform\Metadata\GraphQl\QueryCollection;
use Doctrine\ORM\Mapping as ORM;

#[ApiResource(
    operations: [],
    graphQlOperations: [
        new Query(),
        new QueryCollection(),
    ]
)]
#[ORM\Entity]
#[ORM\Table(name: 'appointment_event')]
#[ORM\Index(columns: ['appointment_id', 'recorded_at'], name: 'idx_event_appointment_time')]
class DoctrineAppointmentEvent
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    #[ApiProperty(identifier: true)]
    public ?int $id = null;

    #[ORM\Column(type: 'uuid')]
    #[ApiProperty(readable: true)]
    public string $appointmentId;

    #[ORM\Column(type: 'string', length: 50)]
    #[ApiProperty(readable: true)]
    public string $type;

    /** @var array<string, mixed> */
    #[ORM\Column(type: 'json')]
    #[ApiProperty(readable: true)]
    public array $payload;

    #[ORM\Column(type: 'datetimetz_immutable')]
    #[ApiProperty(readable: true)]
    public \DateTimeImmutable $recordedAt;

    /**
     * @param array<string, mixed> $payload
     */
    public function __construct(
        string $appointmentId,
        string $type,
        array $payload,
        \DateTimeImmutable $recordedAt
    ) {
        $this->appointmentId = $appointmentId;
        $this->type = $type;
        $this->payload = $payload;
        $this->recordedAt = $recordedAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getAppointmentId(): string
    {
        return $this->appointmentId;
    }

    public function getType(): string
    {
        return $this->type;
    }

    /**
     * @return array<string, mixed>
     */
    public function getPayload(): array
    {
        return $this->payload;
    }

    public function getRecordedAt(): \DateTimeImmutable
    {
        return $this->recordedAt;
    }
}
