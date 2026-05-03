<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Model;

use App\Domain\Exception\InvalidIdException;
use App\Domain\Model\AppointmentId;
use App\Domain\Model\PhysicianId;
use App\Domain\Model\SlotId;
use PHPUnit\Framework\TestCase;

final class EntityIdTest extends TestCase
{
    public function testCanGenerateUuid(): void
    {
        $id = PhysicianId::generate();

        self::assertNotEmpty($id->toString());
        self::assertSame(36, strlen($id->toString()));
    }

    public function testCanCreateFromString(): void
    {
        $uuid = '550e8400-e29b-41d4-a716-446655440000';
        $id = SlotId::fromString($uuid);

        self::assertSame($uuid, $id->toString());
    }

    public function testThrowsOnInvalidUuid(): void
    {
        $this->expectException(InvalidIdException::class);

        AppointmentId::fromString('not-a-uuid');
    }

    public function testEquals(): void
    {
        $uuid = '550e8400-e29b-41d4-a716-446655440000';
        $a = PhysicianId::fromString($uuid);
        $b = PhysicianId::fromString($uuid);

        self::assertTrue($a->equals($b));
    }

    public function testNotEquals(): void
    {
        $a = PhysicianId::generate();
        $b = PhysicianId::generate();

        self::assertFalse($a->equals($b));
    }

    public function testToString(): void
    {
        $id = SlotId::generate();

        self::assertSame($id->toString(), (string) $id);
    }
}
