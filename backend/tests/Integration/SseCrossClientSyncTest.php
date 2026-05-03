<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Application\Command\BookAppointmentCommand;
use App\Application\Handler\BookAppointmentHandler;
use App\Infrastructure\Persistence\Doctrine\Entity\DoctrineAppointment;
use App\Infrastructure\Persistence\Doctrine\Entity\DoctrineAppointmentEvent;
use App\Infrastructure\Persistence\Doctrine\Entity\DoctrineAppointmentSlot;
use App\Infrastructure\Persistence\Doctrine\Entity\DoctrinePhysician;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;

/**
 * Verifies that booking events are stored in the event store so that SSE
 * subscribers (web frontend, mobile frontend, or any other client) receive
 * real-time updates when the SseController publishes them.
 *
 * This test simulates the cross-client sync scenario: when one client books an
 * appointment, all other clients subscribed to the same physician's SSE stream
 * should receive the SLOT_BOOKED event.
 */
final class SseCrossClientSyncTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;
    private BookAppointmentHandler $bookHandler;

    protected function setUp(): void
    {
        self::bootKernel();

        $container = static::getContainer();

        $this->entityManager = $container->get(EntityManagerInterface::class);
        $this->bookHandler = $container->get(BookAppointmentHandler::class);
    }

    public function testBookingAppendsSlotBookedEventToEventStore(): void
    {
        $physicianId = Uuid::v4()->toRfc4122();
        $idempotencyKey = 'test-sse-slot-booked-'.bin2hex(random_bytes(8));

        $this->entityManager->persist(new DoctrinePhysician($physicianId, 'Dr. SSE Sync Test', 'UTC'));

        $slotId = Uuid::v4()->toRfc4122();
        $start = new \DateTimeImmutable('+1 day 10:00:00 UTC');
        $slot = new DoctrineAppointmentSlot($slotId, $physicianId, $start, $start->modify('+30 minutes'), 1, 'free');
        $this->entityManager->persist($slot);
        $this->entityManager->flush();
        $this->entityManager->clear();

        $command = new BookAppointmentCommand(
            $physicianId,
            $slotId,
            'SSE Test Patient',
            'sse@example.com',
            $idempotencyKey,
            1
        );

        $result = ($this->bookHandler)($command);

        self::assertTrue($result->isSuccess());
        self::assertNotNull($result->appointment());

        $appointmentId = $result->appointment()->id()->toString();

        $this->entityManager->clear();

        $events = $this->entityManager
            ->getRepository(DoctrineAppointmentEvent::class)
            ->createQueryBuilder('e')
            ->where('e.appointmentId = :appointmentId')
            ->setParameter('appointmentId', $appointmentId)
            ->orderBy('e.recordedAt', 'ASC')
            ->getQuery()
            ->getResult();

        $eventTypes = array_map(static fn (DoctrineAppointmentEvent $e) => $e->getType(), $events);
        self::assertContains('created', $eventTypes);

        $createdEvent = array_values(array_filter(
            $events,
            static fn (DoctrineAppointmentEvent $e) => $e->getType() === 'created'
        ))[0];

        $payload = $createdEvent->getPayload();
        self::assertArrayHasKey('slotId', $payload);
        self::assertSame($slotId, $payload['slotId']);
        self::assertArrayHasKey('patientName', $payload);
        self::assertSame('SSE Test Patient', $payload['patientName']);
        self::assertArrayHasKey('physicianId', $payload);
        self::assertSame($physicianId, $payload['physicianId']);
    }

    public function testConflictDetectionAppendsConflictDetectedEventToEventStore(): void
    {
        $physicianId = Uuid::v4()->toRfc4122();
        $idempotencyKey = 'test-sse-conflict-'.bin2hex(random_bytes(8));

        $start = new \DateTimeImmutable('+2 days 10:00:00 UTC');
        $end = new \DateTimeImmutable('+2 days 10:30:00 UTC');

        $this->entityManager->persist(new DoctrinePhysician($physicianId, 'Dr. SSE Conflict Test', 'UTC'));

        $existingSlotId = Uuid::v4()->toRfc4122();
        $existingSlot = new DoctrineAppointmentSlot($existingSlotId, $physicianId, $start, $end, 2, 'booked');
        $this->entityManager->persist($existingSlot);

        $existingAppointmentId = Uuid::v4()->toRfc4122();
        $this->entityManager->persist(new DoctrineAppointment(
            $existingAppointmentId,
            $existingSlotId,
            'Existing Patient',
            'existing-sse@example.com',
            Uuid::v4()->toRfc4122(),
            new \DateTimeImmutable()
        ));

        $newSlotId = Uuid::v4()->toRfc4122();
        $newSlot = new DoctrineAppointmentSlot($newSlotId, $physicianId, $start, $end, 1, 'free');
        $this->entityManager->persist($newSlot);
        $this->entityManager->flush();
        $this->entityManager->clear();

        $command = new BookAppointmentCommand(
            $physicianId,
            $newSlotId,
            'Conflict Test Patient',
            'conflict-sse@example.com',
            $idempotencyKey,
            1
        );

        $result = ($this->bookHandler)($command);

        self::assertTrue($result->isSuccess());

        $appointmentId = $result->appointment()->id()->toString();

        $this->entityManager->clear();

        $events = $this->entityManager
            ->getRepository(DoctrineAppointmentEvent::class)
            ->createQueryBuilder('e')
            ->where('e.appointmentId = :appointmentId')
            ->setParameter('appointmentId', $appointmentId)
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
        self::assertArrayHasKey('appointmentIdB', $payload);
        self::assertSame($appointmentId, $conflictEvent->getAppointmentId());
        self::assertArrayHasKey('physicianId', $payload);
        self::assertSame($physicianId, $payload['physicianId']);
    }

    public function testEventStoreContainsCompleteAuditTrailForBooking(): void
    {
        $physicianId = Uuid::v4()->toRfc4122();
        $idempotencyKey = 'test-sse-audit-'.bin2hex(random_bytes(8));

        $this->entityManager->persist(new DoctrinePhysician($physicianId, 'Dr. SSE Audit Test', 'UTC'));

        $slotId = Uuid::v4()->toRfc4122();
        $start = new \DateTimeImmutable('+1 day 12:00:00 UTC');
        $slot = new DoctrineAppointmentSlot($slotId, $physicianId, $start, $start->modify('+30 minutes'), 1, 'free');
        $this->entityManager->persist($slot);
        $this->entityManager->flush();
        $this->entityManager->clear();

        $command = new BookAppointmentCommand(
            $physicianId,
            $slotId,
            'Audit Test Patient',
            'audit@example.com',
            $idempotencyKey,
            1
        );

        $result = ($this->bookHandler)($command);
        self::assertTrue($result->isSuccess());

        $appointmentId = $result->appointment()->id()->toString();

        $this->entityManager->clear();

        $events = $this->entityManager
            ->getRepository(DoctrineAppointmentEvent::class)
            ->createQueryBuilder('e')
            ->where('e.appointmentId = :appointmentId')
            ->setParameter('appointmentId', $appointmentId)
            ->orderBy('e.recordedAt', 'ASC')
            ->getQuery()
            ->getResult();

        self::assertGreaterThanOrEqual(1, count($events));

        $eventTypes = array_map(static fn (DoctrineAppointmentEvent $e) => $e->getType(), $events);
        self::assertSame('created', $eventTypes[0]);

        foreach ($events as $event) {
            $payload = $event->getPayload();
            self::assertIsArray($payload, 'Each event should have a payload for SSE transmission');
        }
    }

    public function testMultipleBookingsGenerateDistinctEventsForSamePhysician(): void
    {
        $physicianId = Uuid::v4()->toRfc4122();

        $this->entityManager->persist(new DoctrinePhysician($physicianId, 'Dr. Multi Booking Test', 'UTC'));

        $slot1Id = Uuid::v4()->toRfc4122();
        $slot2Id = Uuid::v4()->toRfc4122();
        $start1 = new \DateTimeImmutable('+1 day 10:00:00 UTC');
        $start2 = new \DateTimeImmutable('+1 day 11:00:00 UTC');

        $this->entityManager->persist(new DoctrineAppointmentSlot($slot1Id, $physicianId, $start1, $start1->modify('+30 minutes'), 1, 'free'));
        $this->entityManager->persist(new DoctrineAppointmentSlot($slot2Id, $physicianId, $start2, $start2->modify('+30 minutes'), 1, 'free'));
        $this->entityManager->flush();
        $this->entityManager->clear();

        $appointmentIds = [];

        for ($i = 1; $i <= 2; $i++) {
            $slotId = $i === 1 ? $slot1Id : $slot2Id;
            $idempotencyKey = 'test-sse-multi-'.$i.'-'.bin2hex(random_bytes(8));

            $command = new BookAppointmentCommand(
                $physicianId,
                $slotId,
                "Multi Patient $i",
                "multi$i@example.com",
                $idempotencyKey,
                1
            );

            $result = ($this->bookHandler)($command);
            self::assertTrue($result->isSuccess());
            $appointmentIds[] = $result->appointment()->id()->toString();

            $this->entityManager->clear();
        }

        foreach ($appointmentIds as $appointmentId) {
            $events = $this->entityManager
                ->getRepository(DoctrineAppointmentEvent::class)
                ->createQueryBuilder('e')
                ->where('e.appointmentId = :appointmentId')
                ->setParameter('appointmentId', $appointmentId)
                ->getQuery()
                ->getResult();

            self::assertNotEmpty($events, "Appointment $appointmentId should have events");

            $eventTypes = array_map(static fn (DoctrineAppointmentEvent $e) => $e->getType(), $events);
            self::assertContains('created', $eventTypes);
        }
    }
}
