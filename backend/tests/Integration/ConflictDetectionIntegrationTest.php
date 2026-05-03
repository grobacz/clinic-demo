<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Application\Command\BookAppointmentCommand;
use App\Application\Handler\BookAppointmentHandler;
use App\Infrastructure\Persistence\Doctrine\Entity\DoctrineAppointment;
use App\Infrastructure\Persistence\Doctrine\Entity\DoctrineAppointmentEvent;
use App\Infrastructure\Persistence\Doctrine\Entity\DoctrineAppointmentSlot;
use App\Infrastructure\Persistence\Doctrine\Entity\DoctrineConflict;
use App\Infrastructure\Persistence\Doctrine\Entity\DoctrinePhysician;
use App\Tests\DatabaseCleanupTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;

final class ConflictDetectionIntegrationTest extends KernelTestCase
{
    use DatabaseCleanupTrait;

    private EntityManagerInterface $entityManager;
    private BookAppointmentHandler $handler;
    private \Redis $redis;

    protected function setUp(): void
    {
        self::bootKernel();

        $container = static::getContainer();

        $this->entityManager = $container->get(EntityManagerInterface::class);
        $this->handler = $container->get(BookAppointmentHandler::class);
        $this->redis = $container->get(\Redis::class);

        $this->truncateDatabase();
        $this->redis->flushAll();
    }

    public function testBookingOverlappingSlotCreatesConflict(): void
    {
        $physicianId = Uuid::v4()->toRfc4122();
        $this->redis->del('idempotency:test-conflict-detection');

        $start = new \DateTimeImmutable('+2 days 10:00:00 UTC');
        $end = new \DateTimeImmutable('+2 days 10:30:00 UTC');

        $this->entityManager->persist(new DoctrinePhysician($physicianId, 'Dr. Conflict Test', 'UTC'));

        $existingSlotId = Uuid::v4()->toRfc4122();
        $existingSlot = new DoctrineAppointmentSlot(
            $existingSlotId,
            $physicianId,
            $start,
            $end,
            2,
            'booked'
        );
        $this->entityManager->persist($existingSlot);

        $existingAppointmentId = Uuid::v4()->toRfc4122();
        $existingAppointment = new DoctrineAppointment(
            $existingAppointmentId,
            $existingSlotId,
            'Existing Patient',
            'existing@example.com',
            Uuid::v4()->toRfc4122(),
            new \DateTimeImmutable()
        );
        $this->entityManager->persist($existingAppointment);

        $newSlotId = Uuid::v4()->toRfc4122();
        $newSlot = new DoctrineAppointmentSlot(
            $newSlotId,
            $physicianId,
            $start,
            $end,
            1,
            'free'
        );
        $this->entityManager->persist($newSlot);

        $this->entityManager->flush();
        $this->entityManager->clear();

        $idempotencyKey = 'test-conflict-detection';
        $command = new BookAppointmentCommand(
            $physicianId,
            $newSlotId,
            'New Patient',
            'new@example.com',
            $idempotencyKey,
            1
        );

        $result = ($this->handler)($command);

        self::assertTrue($result->isSuccess());

        $conflicts = $this->entityManager
            ->getRepository(DoctrineConflict::class)
            ->createQueryBuilder('c')
            ->where('c.appointmentIdA = :idA OR c.appointmentIdB = :idA')
            ->setParameter('idA', $result->appointment()->id()->toString())
            ->getQuery()
            ->getResult();

        self::assertNotEmpty($conflicts);

        $conflict = $conflicts[0];
        self::assertInstanceOf(DoctrineConflict::class, $conflict);
        self::assertSame('open', $conflict->getStatus());

        $events = $this->entityManager
            ->getRepository(DoctrineAppointmentEvent::class)
            ->createQueryBuilder('e')
            ->where('e.appointmentId = :appointmentId')
            ->setParameter('appointmentId', $result->appointment()->id()->toString())
            ->orderBy('e.recordedAt', 'ASC')
            ->getQuery()
            ->getResult();

        $eventTypes = array_map(static fn (DoctrineAppointmentEvent $e) => $e->getType(), $events);
        self::assertContains('conflict_detected', $eventTypes);

        $conflictEvent = array_values(array_filter(
            $events,
            static fn (DoctrineAppointmentEvent $e) => $e->getType() === 'conflict_detected'
        ))[0];

        $payload = $conflictEvent->getPayload();
        self::assertArrayHasKey('conflictId', $payload);
        self::assertSame($conflict->getId(), $payload['conflictId']);
    }

    public function testNoDuplicateConflictCreatedForSamePair(): void
    {
        $physicianId = Uuid::v4()->toRfc4122();
        $this->redis->del('idempotency:test-no-duplicate');

        $start = new \DateTimeImmutable('+3 days 10:00:00 UTC');
        $end = new \DateTimeImmutable('+3 days 10:30:00 UTC');

        $this->entityManager->persist(new DoctrinePhysician($physicianId, 'Dr. No Duplicate', 'UTC'));

        $slotAId = Uuid::v4()->toRfc4122();
        $slotBId = Uuid::v4()->toRfc4122();

        $slotA = new DoctrineAppointmentSlot($slotAId, $physicianId, $start, $end, 2, 'booked');
        $slotB = new DoctrineAppointmentSlot($slotBId, $physicianId, $start, $end, 1, 'free');

        $this->entityManager->persist($slotA);
        $this->entityManager->persist($slotB);

        $appointmentAId = Uuid::v4()->toRfc4122();
        $appointmentA = new DoctrineAppointment(
            $appointmentAId,
            $slotAId,
            'Patient A',
            'a@example.com',
            Uuid::v4()->toRfc4122(),
            new \DateTimeImmutable()
        );
        $this->entityManager->persist($appointmentA);

        $this->entityManager->flush();
        $this->entityManager->clear();

        $idempotencyKey = 'test-no-duplicate';
        $command = new BookAppointmentCommand(
            $physicianId,
            $slotBId,
            'Patient B',
            'b@example.com',
            $idempotencyKey,
            1
        );

        $result = ($this->handler)($command);
        self::assertTrue($result->isSuccess());

        $conflictsAfterFirst = $this->entityManager
            ->getRepository(DoctrineConflict::class)
            ->createQueryBuilder('c')
            ->where('c.appointmentIdA = :idA OR c.appointmentIdB = :idA')
            ->setParameter('idA', $result->appointment()->id()->toString())
            ->getQuery()
            ->getResult();

        self::assertCount(1, $conflictsAfterFirst);

        $this->entityManager->clear();
    }

    public function testNonOverlappingSlotsDoNotCreateConflict(): void
    {
        $physicianId = Uuid::v4()->toRfc4122();
        $this->redis->del('idempotency:test-no-conflict');

        $this->entityManager->persist(new DoctrinePhysician($physicianId, 'Dr. No Overlap', 'UTC'));

        $existingStart = new \DateTimeImmutable('+4 days 10:00:00 UTC');
        $existingEnd = new \DateTimeImmutable('+4 days 10:30:00 UTC');

        $existingSlotId = Uuid::v4()->toRfc4122();
        $existingSlot = new DoctrineAppointmentSlot(
            $existingSlotId,
            $physicianId,
            $existingStart,
            $existingEnd,
            2,
            'booked'
        );
        $this->entityManager->persist($existingSlot);

        $existingAppointmentId = Uuid::v4()->toRfc4122();
        $existingAppointment = new DoctrineAppointment(
            $existingAppointmentId,
            $existingSlotId,
            'Existing Patient',
            'existing@example.com',
            Uuid::v4()->toRfc4122(),
            new \DateTimeImmutable()
        );
        $this->entityManager->persist($existingAppointment);

        $newSlotStart = new \DateTimeImmutable('+4 days 11:00:00 UTC');
        $newSlotEnd = new \DateTimeImmutable('+4 days 11:30:00 UTC');

        $newSlotId = Uuid::v4()->toRfc4122();
        $newSlot = new DoctrineAppointmentSlot(
            $newSlotId,
            $physicianId,
            $newSlotStart,
            $newSlotEnd,
            1,
            'free'
        );
        $this->entityManager->persist($newSlot);

        $this->entityManager->flush();
        $this->entityManager->clear();

        $idempotencyKey = 'test-no-conflict';
        $command = new BookAppointmentCommand(
            $physicianId,
            $newSlotId,
            'New Patient',
            'new@example.com',
            $idempotencyKey,
            1
        );

        $result = ($this->handler)($command);

        self::assertTrue($result->isSuccess());

        $conflicts = $this->entityManager
            ->getRepository(DoctrineConflict::class)
            ->createQueryBuilder('c')
            ->where('c.appointmentIdA = :idA OR c.appointmentIdB = :idA')
            ->setParameter('idA', $result->appointment()->id()->toString())
            ->getQuery()
            ->getResult();

        self::assertEmpty($conflicts);
    }
}
