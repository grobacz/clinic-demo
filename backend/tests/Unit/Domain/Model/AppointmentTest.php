<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Model;

use App\Domain\Model\Appointment;
use App\Domain\Model\AppointmentId;
use App\Domain\Model\Email;
use App\Domain\Model\Patient;
use App\Domain\Model\SlotId;
use PHPUnit\Framework\TestCase;

final class AppointmentTest extends TestCase
{
    public function testCanCreateAppointment(): void
    {
        $appointment = new Appointment(
            AppointmentId::generate(),
            SlotId::generate(),
            new Patient('John Doe', new Email('john@example.com')),
            'key-123',
            new \DateTimeImmutable('2024-01-01 10:00:00')
        );

        self::assertSame('John Doe', $appointment->patient()->name());
        self::assertSame('key-123', $appointment->idempotencyKey());
    }

    public function testThrowsOnEmptyIdempotencyKey(): void
    {
        $this->expectException(\DomainException::class);

        new Appointment(
            AppointmentId::generate(),
            SlotId::generate(),
            new Patient('John Doe', new Email('john@example.com')),
            '  ',
            new \DateTimeImmutable()
        );
    }
}
