<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Model;

use App\Domain\Model\AvailabilityException;
use App\Domain\Model\PhysicianId;
use PHPUnit\Framework\TestCase;

final class AvailabilityExceptionTest extends TestCase
{
    public function testCanCreateUnavailableException(): void
    {
        $physicianId = PhysicianId::generate();
        $date = new \DateTimeImmutable('2024-12-25');

        $exception = new AvailabilityException(
            'exc-1',
            $physicianId,
            $date,
            false,
            'Christmas holiday'
        );

        self::assertSame('exc-1', $exception->id());
        self::assertTrue($exception->physicianId()->equals($physicianId));
        self::assertSame($date, $exception->date());
        self::assertFalse($exception->isAvailable());
        self::assertSame('Christmas holiday', $exception->reason());
    }

    public function testCanCreateAvailableException(): void
    {
        $exception = new AvailabilityException(
            'exc-2',
            PhysicianId::generate(),
            new \DateTimeImmutable('2024-07-04'),
            true,
            'Special opening day'
        );

        self::assertTrue($exception->isAvailable());
        self::assertSame('Special opening day', $exception->reason());
    }

    public function testCanCreateExceptionWithoutReason(): void
    {
        $exception = new AvailabilityException(
            'exc-3',
            PhysicianId::generate(),
            new \DateTimeImmutable('2024-01-01'),
            false
        );

        self::assertNull($exception->reason());
    }
}
