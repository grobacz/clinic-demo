<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Model;

use App\Domain\Model\Physician;
use App\Domain\Model\PhysicianId;
use PHPUnit\Framework\TestCase;

final class PhysicianTest extends TestCase
{
    public function testCanCreatePhysician(): void
    {
        $physician = new Physician(
            PhysicianId::generate(),
            'Dr. Smith',
            'Europe/Warsaw'
        );

        self::assertSame('Dr. Smith', $physician->name());
        self::assertSame('Europe/Warsaw', $physician->timezone());
    }

    public function testDefaultsToUtc(): void
    {
        $physician = new Physician(PhysicianId::generate(), 'Dr. Jones');

        self::assertSame('UTC', $physician->timezone());
    }

    public function testThrowsOnEmptyName(): void
    {
        $this->expectException(\DomainException::class);

        new Physician(PhysicianId::generate(), '  ');
    }

    public function testThrowsOnInvalidTimezone(): void
    {
        $this->expectException(\DomainException::class);

        new Physician(PhysicianId::generate(), 'Dr. Smith', 'Mars/Colony');
    }
}
