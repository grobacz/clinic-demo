<?php

declare(strict_types=1);

namespace App\Tests\Unit\Application\Handler;

use App\Application\Command\CancelAppointmentCommand;
use App\Application\Event\EventPublisher;
use App\Application\Handler\CancelAppointmentHandler;
use App\Domain\Model\Appointment;
use App\Domain\Model\AppointmentId;
use App\Domain\Model\Email;
use App\Domain\Model\Patient;
use App\Domain\Model\PhysicianId;
use App\Domain\Model\SlotId;
use App\Domain\Model\SlotStatus;
use App\Domain\Model\TimeRange;
use App\Domain\Model\Version;
use App\Domain\Repository\AppointmentRepository;
use App\Domain\Repository\AppointmentSlotRepository;
use App\Domain\Repository\EventStore;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
final class CancelAppointmentHandlerTest extends TestCase
{
    private AppointmentRepository $appointmentRepository;
    private AppointmentSlotRepository $slotRepository;
    private EventStore $eventStore;
    private EventPublisher $eventPublisher;
    private CancelAppointmentHandler $handler;

    protected function setUp(): void
    {
        $this->appointmentRepository = $this->createMock(AppointmentRepository::class);
        $this->slotRepository = $this->createMock(AppointmentSlotRepository::class);
        $this->eventStore = $this->createMock(EventStore::class);
        $this->eventPublisher = $this->createMock(EventPublisher::class);

        $this->handler = new CancelAppointmentHandler(
            $this->appointmentRepository,
            $this->slotRepository,
            $this->eventStore,
            $this->eventPublisher
        );
    }

    public function testThrowsWhenAppointmentNotFound(): void
    {
        $this->appointmentRepository->method('find')->willReturn(null);

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('Appointment not found.');

        ($this->handler)(new CancelAppointmentCommand(AppointmentId::generate()->toString()));
    }

    public function testThrowsWhenSlotNotFound(): void
    {
        $appointment = $this->createAppointment();
        $this->appointmentRepository->method('find')->willReturn($appointment);
        $this->slotRepository->method('find')->willReturn(null);

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('Slot not found.');

        ($this->handler)(new CancelAppointmentCommand($appointment->id()->toString()));
    }

    public function testSuccessfulCancellation(): void
    {
        $appointment = $this->createAppointment();
        $slot = $this->createBookedSlot($appointment->slotId());

        $this->appointmentRepository->method('find')->willReturn($appointment);
        $this->slotRepository->method('find')->willReturn($slot);
        $this->slotRepository->expects(self::once())->method('save');
        $this->eventStore->expects(self::once())->method('append');
        $this->eventPublisher->expects(self::once())->method('publish');

        ($this->handler)(new CancelAppointmentCommand($appointment->id()->toString()));

        self::assertTrue($slot->isFree());
        self::assertSame(2, $slot->version()->value());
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

    private function createBookedSlot(SlotId $slotId): \App\Domain\Model\AppointmentSlot
    {
        return new \App\Domain\Model\AppointmentSlot(
            $slotId,
            PhysicianId::generate(),
            new TimeRange(
                new \DateTimeImmutable('2024-01-01 10:00:00'),
                new \DateTimeImmutable('2024-01-01 11:00:00')
            ),
            new Version(1),
            SlotStatus::BOOKED
        );
    }
}
