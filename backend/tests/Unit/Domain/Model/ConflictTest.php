<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Model;

use App\Domain\Model\AppointmentId;
use App\Domain\Model\Conflict;
use App\Domain\Model\ConflictId;
use App\Domain\Model\PhysicianId;
use PHPUnit\Framework\TestCase;

final class ConflictTest extends TestCase
{
    public function testCanCreateConflict(): void
    {
        $conflict = new Conflict(
            ConflictId::generate(),
            PhysicianId::generate(),
            AppointmentId::generate(),
            AppointmentId::generate(),
            new \DateTimeImmutable('2024-01-01 10:00:00')
        );

        self::assertSame('open', $conflict->status());
    }

    public function testCanCreateResolvedConflict(): void
    {
        $conflict = new Conflict(
            ConflictId::generate(),
            PhysicianId::generate(),
            AppointmentId::generate(),
            AppointmentId::generate(),
            new \DateTimeImmutable(),
            'resolved'
        );

        self::assertSame('resolved', $conflict->status());
    }

    public function testThrowsOnInvalidStatus(): void
    {
        $this->expectException(\DomainException::class);

        new Conflict(
            ConflictId::generate(),
            PhysicianId::generate(),
            AppointmentId::generate(),
            AppointmentId::generate(),
            new \DateTimeImmutable(),
            'invalid'
        );
    }

    public function testResolve(): void
    {
        $conflict = new Conflict(
            ConflictId::generate(),
            PhysicianId::generate(),
            AppointmentId::generate(),
            AppointmentId::generate(),
            new \DateTimeImmutable()
        );

        $conflict->resolve();

        self::assertSame('resolved', $conflict->status());
        self::assertNotNull($conflict->resolvedAt());
    }
}
