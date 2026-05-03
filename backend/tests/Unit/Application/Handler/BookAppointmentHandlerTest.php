<?php

declare(strict_types=1);

namespace App\Tests\Unit\Application\Handler;

use App\Application\Command\BookAppointmentCommand;
use App\Application\Dto\BookingResult;
use App\Application\Event\EventPublisher;
use App\Application\Handler\BookAppointmentHandler;
use App\Application\Transaction\TransactionRunner;
use App\Domain\Exception\OptimisticLockException;
use App\Domain\Model\PhysicianId;
use App\Domain\Model\SlotId;
use App\Domain\Model\SlotStatus;
use App\Domain\Model\TimeRange;
use App\Domain\Model\Version;
use App\Domain\Repository\AppointmentRepository;
use App\Domain\Repository\AppointmentSlotRepository;
use App\Domain\Repository\ConflictRepository;
use App\Domain\Repository\EventStore;
use App\Domain\Repository\IdempotencyStore;
use App\Domain\Service\ConflictDetector;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
final class BookAppointmentHandlerTest extends TestCase
{
    private AppointmentSlotRepository $slotRepository;
    private AppointmentRepository $appointmentRepository;
    private EventStore $eventStore;
    private ConflictDetector $conflictDetector;
    private ConflictRepository $conflictRepository;
    private IdempotencyStore $idempotencyStore;
    private EventPublisher $eventPublisher;
    private TransactionRunner $transactionRunner;
    private BookAppointmentHandler $handler;

    protected function setUp(): void
    {
        $this->slotRepository = $this->createMock(AppointmentSlotRepository::class);
        $this->appointmentRepository = $this->createMock(AppointmentRepository::class);
        $this->eventStore = $this->createMock(EventStore::class);
        $this->conflictDetector = $this->createMock(ConflictDetector::class);
        $this->conflictRepository = $this->createMock(ConflictRepository::class);
        $this->idempotencyStore = $this->createMock(IdempotencyStore::class);
        $this->eventPublisher = $this->createMock(EventPublisher::class);
        $this->transactionRunner = $this->createMock(TransactionRunner::class);
        $this->transactionRunner
            ->method('run')
            ->willReturnCallback(static fn (callable $operation): mixed => $operation());

        $this->handler = new BookAppointmentHandler(
            $this->slotRepository,
            $this->appointmentRepository,
            $this->eventStore,
            $this->conflictDetector,
            $this->conflictRepository,
            $this->idempotencyStore,
            $this->eventPublisher,
            $this->transactionRunner
        );
    }

    public function testReturnsCachedResultWhenIdempotencyKeyExists(): void
    {
        $cached = BookingResult::failure('cached');
        $this->idempotencyStore->method('getResult')->willReturn($cached);

        $command = new BookAppointmentCommand(
            PhysicianId::generate()->toString(),
            SlotId::generate()->toString(),
            'John Doe',
            'john@example.com',
            'key-123',
            1
        );

        $result = ($this->handler)($command);

        self::assertSame($cached, $result);
    }

    public function testReturnsFailureWhenSlotNotFound(): void
    {
        $this->idempotencyStore->method('getResult')->willReturn(null);
        $this->slotRepository->method('find')->willReturn(null);

        $command = new BookAppointmentCommand(
            PhysicianId::generate()->toString(),
            SlotId::generate()->toString(),
            'John Doe',
            'john@example.com',
            'key-123',
            1
        );

        $result = ($this->handler)($command);

        self::assertFalse($result->isSuccess());
        self::assertSame('Slot not found.', $result->error());
    }

    public function testReturnsFailureWhenSlotNotFree(): void
    {
        $this->idempotencyStore->method('getResult')->willReturn(null);

        $slot = $this->createBookedSlot();
        $this->slotRepository->method('find')->willReturn($slot);

        $command = new BookAppointmentCommand(
            PhysicianId::generate()->toString(),
            SlotId::generate()->toString(),
            'John Doe',
            'john@example.com',
            'key-123',
            1
        );

        $result = ($this->handler)($command);

        self::assertFalse($result->isSuccess());
        self::assertSame('Slot is not available.', $result->error());
        self::assertSame(1, $result->currentVersion());
    }

    public function testThrowsOptimisticLockExceptionOnVersionMismatch(): void
    {
        $this->idempotencyStore->method('getResult')->willReturn(null);

        $slot = $this->createFreeSlot();
        $this->slotRepository->method('find')->willReturn($slot);
        $this->slotRepository->method('updateStatusWithVersion')->willReturn(false);

        $this->appointmentRepository->expects(self::once())->method('save');

        $command = new BookAppointmentCommand(
            $slot->physicianId()->toString(),
            $slot->id()->toString(),
            'John Doe',
            'john@example.com',
            'key-123',
            1
        );

        $this->expectException(OptimisticLockException::class);

        ($this->handler)($command);
    }

    public function testSuccessfulBooking(): void
    {
        $this->idempotencyStore->method('getResult')->willReturn(null);

        $slot = $this->createFreeSlot();
        $this->slotRepository->method('find')->willReturn($slot);
        $this->slotRepository->method('updateStatusWithVersion')->willReturn(true);

        $this->appointmentRepository->expects(self::once())->method('save');
        $this->eventStore->expects(self::once())->method('append');
        $this->conflictDetector->method('detectFor')->willReturn([]);
        $this->idempotencyStore->expects(self::once())->method('storeResult');
        $this->eventPublisher->expects(self::once())->method('publish');

        $command = new BookAppointmentCommand(
            $slot->physicianId()->toString(),
            $slot->id()->toString(),
            'John Doe',
            'john@example.com',
            'key-123',
            1
        );

        $result = ($this->handler)($command);

        self::assertTrue($result->isSuccess());
        self::assertNotNull($result->appointment());
        self::assertSame('John Doe', $result->appointment()->patient()->name());
    }

    public function testSavesConflictsWhenDetected(): void
    {
        $this->idempotencyStore->method('getResult')->willReturn(null);

        $slot = $this->createFreeSlot();
        $this->slotRepository->method('find')->willReturn($slot);
        $this->slotRepository->method('updateStatusWithVersion')->willReturn(true);

        $conflict = new \App\Domain\Model\Conflict(
            \App\Domain\Model\ConflictId::generate(),
            $slot->physicianId(),
            \App\Domain\Model\AppointmentId::generate(),
            \App\Domain\Model\AppointmentId::generate(),
            new \DateTimeImmutable()
        );
        $this->conflictDetector->method('detectFor')->willReturn([$conflict]);
        $this->conflictRepository->expects(self::once())->method('save')->with($conflict);

        $command = new BookAppointmentCommand(
            $slot->physicianId()->toString(),
            $slot->id()->toString(),
            'John Doe',
            'john@example.com',
            'key-123',
            1
        );

        $result = ($this->handler)($command);

        self::assertTrue($result->isSuccess());
    }

    public function testAppendsConflictDetectedEventToEventStore(): void
    {
        $this->idempotencyStore->method('getResult')->willReturn(null);

        $slot = $this->createFreeSlot();
        $this->slotRepository->method('find')->willReturn($slot);
        $this->slotRepository->method('updateStatusWithVersion')->willReturn(true);

        $conflict = new \App\Domain\Model\Conflict(
            \App\Domain\Model\ConflictId::generate(),
            $slot->physicianId(),
            \App\Domain\Model\AppointmentId::generate(),
            \App\Domain\Model\AppointmentId::generate(),
            new \DateTimeImmutable()
        );
        $this->conflictDetector->method('detectFor')->willReturn([$conflict]);
        $this->conflictRepository->method('save');

        $eventStoreCalls = [];
        $this->eventStore->method('append')
            ->willReturnCallback(function (\App\Domain\Event\DomainEvent $event) use (&$eventStoreCalls): void {
                $eventStoreCalls[] = $event;
            });

        $command = new BookAppointmentCommand(
            $slot->physicianId()->toString(),
            $slot->id()->toString(),
            'John Doe',
            'john@example.com',
            'key-conflict-event',
            1
        );

        ($this->handler)($command);

        $conflictEvents = array_filter(
            $eventStoreCalls,
            static fn ($e) => $e instanceof \App\Domain\Event\ConflictDetected
        );

        self::assertCount(1, $conflictEvents);
    }

    public function testPublishesConflictDetectedEventAfterCommit(): void
    {
        $this->idempotencyStore->method('getResult')->willReturn(null);

        $slot = $this->createFreeSlot();
        $this->slotRepository->method('find')->willReturn($slot);
        $this->slotRepository->method('updateStatusWithVersion')->willReturn(true);

        $conflict = new \App\Domain\Model\Conflict(
            \App\Domain\Model\ConflictId::generate(),
            $slot->physicianId(),
            \App\Domain\Model\AppointmentId::generate(),
            \App\Domain\Model\AppointmentId::generate(),
            new \DateTimeImmutable()
        );
        $this->conflictDetector->method('detectFor')->willReturn([$conflict]);
        $this->conflictRepository->method('save');
        $this->eventStore->method('append');

        $publishedEvents = [];
        $this->eventPublisher->method('publish')
            ->willReturnCallback(function (\App\Domain\Event\DomainEvent $event) use (&$publishedEvents): void {
                $publishedEvents[] = $event;
            });

        $command = new BookAppointmentCommand(
            $slot->physicianId()->toString(),
            $slot->id()->toString(),
            'John Doe',
            'john@example.com',
            'key-conflict-publish',
            1
        );

        ($this->handler)($command);

        $conflictEvents = array_filter(
            $publishedEvents,
            static fn ($e) => $e instanceof \App\Domain\Event\ConflictDetected
        );

        self::assertCount(1, $conflictEvents);
    }

    private function createFreeSlot(): \App\Domain\Model\AppointmentSlot
    {
        return new \App\Domain\Model\AppointmentSlot(
            SlotId::generate(),
            PhysicianId::generate(),
            new TimeRange(
                new \DateTimeImmutable('2024-01-01 10:00:00'),
                new \DateTimeImmutable('2024-01-01 11:00:00')
            )
        );
    }

    private function createBookedSlot(): \App\Domain\Model\AppointmentSlot
    {
        return new \App\Domain\Model\AppointmentSlot(
            SlotId::generate(),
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
