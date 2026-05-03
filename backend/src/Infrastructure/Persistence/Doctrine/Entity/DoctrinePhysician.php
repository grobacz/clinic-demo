<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Entity;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GraphQl\Query;
use ApiPlatform\Metadata\GraphQl\QueryCollection;
use App\Domain\Model\Physician as DomainPhysician;
use App\Domain\Model\PhysicianId;
use Doctrine\ORM\Mapping as ORM;

#[ApiResource(
    graphQlOperations: [
        new Query(),
        new QueryCollection(),
    ]
)]
#[ORM\Entity]
#[ORM\Table(name: 'physician')]
class DoctrinePhysician
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    #[ApiProperty(identifier: true)]
    public string $id;

    #[ORM\Column(type: 'string', length: 255)]
    #[ApiProperty(readable: true)]
    public string $name;

    #[ORM\Column(type: 'string', length: 50)]
    #[ApiProperty(readable: true)]
    public string $timezone;

    public function __construct(string $id, string $name, string $timezone)
    {
        $this->id = $id;
        $this->name = $name;
        $this->timezone = $timezone;
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getTimezone(): string
    {
        return $this->timezone;
    }

    public function toDomain(): DomainPhysician
    {
        return new DomainPhysician(
            PhysicianId::fromString($this->id),
            $this->name,
            $this->timezone
        );
    }

    public static function fromDomain(DomainPhysician $physician): self
    {
        return new self(
            $physician->id()->toString(),
            $physician->name(),
            $physician->timezone()
        );
    }
}
