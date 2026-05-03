<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Model;

use App\Domain\Exception\SlotNotAvailableException;
use App\Domain\Model\Appointment;
use App\Domain\Model\AppointmentSlot;
use App\Domain\Model\Email;
use App\Domain\Model\Patient;
use App\Domain\Model\PhysicianId;
use App\Domain\Model\SlotId;
use App\Domain\Model\SlotStatus;
use App\Domain\Model\TimeRange;
use App\Domain\Model\Version;
use PHPUnit\Framework\TestCase;

final class AppointmentSlotTest extends TestCase
{
    private PhysicianId $physicianId;
    private TimeRange $timeRange;

    protected function setUp(): void
    {
        $this->physicianId = PhysicianId::generate();
        $this->timeRange = new TimeRange(
            new \DateTimeImmutable('2024-01-01 10:00:00'),
            new \DateTimeImmutable('2024-01-01 11:00:00')
        );
    }

    public function testCanCreateSlot(): void
    {
        $slot = new AppointmentSlot(SlotId::generate(), $this->physicianId, $this->timeRange);

        self::assertTrue($slot->isFree());
        self::assertTrue($slot->status()->isBookable());
        self::assertSame(1, $slot->version()->value());
    }

    public function testCanCreateWithExplicitVersionAndStatus(): void
    {
        $slot = new AppointmentSlot(
            SlotId::generate(),
            $this->physicianId,
            $this->timeRange,
            new Version(3),
            SlotStatus::HELD
        );

        self::assertSame(3, $slot->version()->value());
        self::assertSame(SlotStatus::HELD, $slot->status());
    }

    public function testBookTransitionsToBookedAndIncrementsVersion(): void
    {
        $slot = new AppointmentSlot(SlotId::generate(), $this->physicianId, $this->timeRange);

        $patient = new Patient('John Doe', new Email('john@example.com'));
        $appointment = $slot->book($patient, 'idem-key-123');

        self::assertInstanceOf(Appointment::class, $appointment);
        self::assertTrue($slot->status()->isBooked());
        self::assertSame(2, $slot->version()->value());
        self::assertSame('John Doe', $appointment->patient()->name());
        self::assertSame('idem-key-123', $appointment->idempotencyKey());
    }

    public function testBookThrowsWhenNotFree(): void
    {
        $this->expectException(SlotNotAvailableException::class);

        $slot = new AppointmentSlot(
            SlotId::generate(),
            $this->physicianId,
            $this->timeRange,
            null,
            SlotStatus::BOOKED
        );

        $patient = new Patient('John Doe', new Email('john@example.com'));
        $slot->book($patient, 'idem-key-123');
    }

    public function testCancelTransitionsToFreeAndIncrementsVersion(): void
    {
        $slot = new AppointmentSlot(
            SlotId::generate(),
            $this->physicianId,
            $this->timeRange,
            null,
            SlotStatus::BOOKED
        );

        $slot->cancel();

        self::assertTrue($slot->status()->isFree());
        self::assertSame(2, $slot->version()->value());
    }

    public function testCancelThrowsWhenNotBooked(): void
    {
        $this->expectException(\DomainException::class);

        $slot = new AppointmentSlot(SlotId::generate(), $this->physicianId, $this->timeRange);

        $slot->cancel();
    }

    public function testOverlapsWithSamePhysicianAndTime(): void
    {
        $slotA = new AppointmentSlot(SlotId::generate(), $this->physicianId, $this->timeRange);
        $slotB = new AppointmentSlot(
            SlotId::generate(),
            $this->physicianId,
            new TimeRange(
                new \DateTimeImmutable('2024-01-01 10:30:00'),
                new \DateTimeImmutable('2024-01-01 11:30:00')
            )
        );

        self::assertTrue($slotA->overlapsWith($slotB));
    }

    public function testDoesNotOverlapWithDifferentPhysician(): void
    {
        $slotA = new AppointmentSlot(SlotId::generate(), $this->physicianId, $this->timeRange);
        $slotB = new AppointmentSlot(
            SlotId::generate(),
            PhysicianId::generate(),
            new TimeRange(
                new \DateTimeImmutable('2024-01-01 10:30:00'),
                new \DateTimeImmutable('2024-01-01 11:30:00')
            )
        );

        self::assertFalse($slotA->overlapsWith($slotB));
    }
}
