<?php

declare(strict_types=1);

namespace App\Tests\Unit\Application\Dto;

use App\Application\Dto\BookingResult;
use App\Domain\Model\Appointment;
use App\Domain\Model\AppointmentId;
use App\Domain\Model\Email;
use App\Domain\Model\Patient;
use App\Domain\Model\SlotId;
use PHPUnit\Framework\TestCase;

final class BookingResultTest extends TestCase
{
    public function testSuccessResult(): void
    {
        $appointment = $this->createAppointment();
        $result = BookingResult::success($appointment);

        self::assertTrue($result->isSuccess());
        self::assertSame($appointment, $result->appointment());
        self::assertNull($result->error());
        self::assertNull($result->currentVersion());
    }

    public function testFailureResult(): void
    {
        $result = BookingResult::failure('Slot taken', 5);

        self::assertFalse($result->isSuccess());
        self::assertNull($result->appointment());
        self::assertSame('Slot taken', $result->error());
        self::assertSame(5, $result->currentVersion());
    }

    public function testFromCachedResult(): void
    {
        $appointment = $this->createAppointment();
        $result = BookingResult::fromCached($appointment);

        self::assertTrue($result->isSuccess());
        self::assertSame($appointment, $result->appointment());
    }

    private function createAppointment(): Appointment
    {
        return new Appointment(
            AppointmentId::generate(),
            SlotId::generate(),
            new Patient('John Doe', new Email('john@example.com')),
            'key-123',
            new \DateTimeImmutable()
        );
    }
}
