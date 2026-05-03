<?php

declare(strict_types=1);

namespace App\Tests\Api;

use ApiPlatform\Symfony\Bundle\Test\ApiTestCase;
use App\Infrastructure\Persistence\Doctrine\Entity\DoctrineAppointment;
use App\Infrastructure\Persistence\Doctrine\Entity\DoctrineAppointmentEvent;
use App\Infrastructure\Persistence\Doctrine\Entity\DoctrineAppointmentSlot;
use App\Infrastructure\Persistence\Doctrine\Entity\DoctrineConflict;
use App\Infrastructure\Persistence\Doctrine\Entity\DoctrinePhysician;
use App\Tests\DatabaseCleanupTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;

class BookingTest extends ApiTestCase
{
    use DatabaseCleanupTrait;

    protected static ?bool $alwaysBootKernel = true;

    protected function setUp(): void
    {
        parent::setUp();
        self::bootKernel();
        $this->truncateDatabase();
        static::getContainer()->get(\Redis::class)->flushAll();
    }

    private function createClient(): \ApiPlatform\Symfony\Bundle\Test\Client
    {
        return static::createClient();
    }

    public function testBookAppointmentHappyPath(): void
    {
        $client = $this->createClient();
        $container = static::getContainer();
        /** @var EntityManagerInterface $em */
        $em = $container->get(EntityManagerInterface::class);

        $physicianId = Uuid::v4()->toRfc4122();
        $physician = new DoctrinePhysician($physicianId, 'Dr. API Test', 'UTC');
        $em->persist($physician);

        $slotId = Uuid::v4()->toRfc4122();
        $startTime = new \DateTimeImmutable('tomorrow 10:00:00');
        $endTime = new \DateTimeImmutable('tomorrow 10:30:00');
        $slot = new DoctrineAppointmentSlot($slotId, $physicianId, $startTime, $endTime, 1, 'free');
        $em->persist($slot);

        $em->flush();

        $appointmentId = Uuid::v4()->toRfc4122();
        $idempotencyKey = Uuid::v4()->toRfc4122();
        $query = <<<'GRAPHQL'
mutation Book($input: bookAppointmentInput!) {
  bookAppointment(input: $input) {
    appointmentId
      patientName
      slotId
      success
}
GRAPHQL;

        $response = $client->request('POST', '/api/graphql', [
            'json' => [
                'query' => $query,
                'variables' => [
                    'input' => [
                        'id' => $appointmentId,
                        'physicianId' => $physicianId,
                        'slotId' => $slotId,
                        'patientName' => 'John Doe',
                        'patientEmail' => 'john@example.com',
                        'idempotencyKey' => $idempotencyKey,
                        'expectedVersion' => 1,
                    ],
                ],
            ],
        ]);

        $this->assertResponseStatusCodeSame(200);
        $data = $response->toArray();
        $this->assertArrayNotHasKey('errors', $data, 'Booking should not have errors: '.json_encode($data['errors'] ?? []));

        $em->clear();
        $createdAppointment = $em->getRepository(DoctrineAppointment::class)->findOneBy(['idempotencyKey' => $idempotencyKey]);
        $this->assertNotNull($createdAppointment);
        $this->assertSame('John Doe', $createdAppointment->getPatientName());
        $this->assertSame('john@example.com', $createdAppointment->getPatientEmail());
        $this->assertSame($slotId, $createdAppointment->getSlotId());

        $updatedSlot = $em->find(DoctrineAppointmentSlot::class, $slotId);
        $this->assertSame('booked', $updatedSlot->getStatus());
        $this->assertSame(2, $updatedSlot->getVersion());
    }

    public function testBookAppointmentOptimisticLocking(): void
    {
        $client = $this->createClient();
        $container = static::getContainer();
        /** @var EntityManagerInterface $em */
        $em = $container->get(EntityManagerInterface::class);

        $physicianId = Uuid::v4()->toRfc4122();
        $physician = new DoctrinePhysician($physicianId, 'Dr. Lock Test', 'UTC');
        $em->persist($physician);

        $slotId = Uuid::v4()->toRfc4122();
        $slot = new DoctrineAppointmentSlot(
            $slotId,
            $physicianId,
            new \DateTimeImmutable('tomorrow 11:00:00'),
            new \DateTimeImmutable('tomorrow 11:30:00'),
            5,
            'free'
        );
        $em->persist($slot);
        $em->flush();

        $query = <<<'GRAPHQL'
mutation Book($input: bookAppointmentInput!) {
  bookAppointment(input: $input) {
    appointmentId
      patientName
      slotId
      success
}
GRAPHQL;

        $response = $client->request('POST', '/api/graphql', [
            'json' => [
                'query' => $query,
                'variables' => [
                    'input' => [
                        'id' => Uuid::v4()->toRfc4122(),
                        'physicianId' => $physicianId,
                        'slotId' => $slotId,
                        'patientName' => 'Locker',
                        'patientEmail' => 'lock@example.com',
                        'idempotencyKey' => Uuid::v4()->toRfc4122(),
                        'expectedVersion' => 1,
                    ],
                ],
            ],
        ]);

        $this->assertResponseStatusCodeSame(200);
        $data = $response->toArray();
        $this->assertArrayHasKey('errors', $data);
        $this->assertSame(409, $data['errors'][0]['extensions']['status']);
        $this->assertStringContainsString('modified by another transaction', $data['errors'][0]['message']);
    }

    public function testBookAppointmentIdempotency(): void
    {
        $client = $this->createClient();
        $container = static::getContainer();
        /** @var EntityManagerInterface $em */
        $em = $container->get(EntityManagerInterface::class);

        $physicianId = Uuid::v4()->toRfc4122();
        $physician = new DoctrinePhysician($physicianId, 'Dr. Idempotency', 'UTC');
        $em->persist($physician);

        $slotId = Uuid::v4()->toRfc4122();
        $slot = new DoctrineAppointmentSlot(
            $slotId,
            $physicianId,
            new \DateTimeImmutable('tomorrow 12:00:00'),
            new \DateTimeImmutable('tomorrow 12:30:00'),
            1,
            'free'
        );
        $em->persist($slot);
        $em->flush();

        $appointmentId = Uuid::v4()->toRfc4122();
        $idempotencyKey = Uuid::v4()->toRfc4122();
        $query = <<<'GRAPHQL'
mutation Book($input: bookAppointmentInput!) {
  bookAppointment(input: $input) {
    appointmentId
      patientName
      slotId
      success
}
GRAPHQL;

        $variables = [
            'input' => [
                'id' => $appointmentId,
                'physicianId' => $physicianId,
                'slotId' => $slotId,
                'patientName' => 'Idempotent Patient',
                'patientEmail' => 'idempotent@example.com',
                'idempotencyKey' => $idempotencyKey,
                'expectedVersion' => 1,
            ],
        ];

        $firstResponse = $client->request('POST', '/api/graphql', [
            'json' => ['query' => $query, 'variables' => $variables],
        ]);

        $this->assertResponseStatusCodeSame(200);
        $firstData = $firstResponse->toArray();
        $this->assertArrayNotHasKey('errors', $firstData);
        $firstAppointmentId = $firstData['data']['bookAppointment']['appointment']['id'];

        $secondResponse = $client->request('POST', '/api/graphql', [
            'json' => ['query' => $query, 'variables' => $variables],
        ]);

        $this->assertResponseStatusCodeSame(200);
        $secondData = $secondResponse->toArray();
        $this->assertArrayNotHasKey('errors', $secondData);
        $this->assertSame($firstAppointmentId, $secondData['data']['bookAppointment']['appointment']['id']);

        $em->clear();
        $count = $em->getRepository(DoctrineAppointment::class)
            ->createQueryBuilder('a')
            ->select('COUNT(a.id)')
            ->where('a.idempotencyKey = :key')
            ->setParameter('key', $idempotencyKey)
            ->getQuery()
            ->getSingleScalarResult();
        $this->assertSame(1, (int) $count);
    }

    public function testCancelAppointmentMutation(): void
    {
        $client = $this->createClient();
        $container = static::getContainer();
        /** @var EntityManagerInterface $em */
        $em = $container->get(EntityManagerInterface::class);

        $physicianId = Uuid::v4()->toRfc4122();
        $physician = new DoctrinePhysician($physicianId, 'Dr. Cancel', 'UTC');
        $em->persist($physician);

        $slotId = Uuid::v4()->toRfc4122();
        $slot = new DoctrineAppointmentSlot(
            $slotId,
            $physicianId,
            new \DateTimeImmutable('tomorrow 14:00:00'),
            new \DateTimeImmutable('tomorrow 14:30:00'),
            1,
            'free'
        );
        $em->persist($slot);

        $appointmentId = Uuid::v4()->toRfc4122();
        $appointment = new DoctrineAppointment(
            $appointmentId,
            $slotId,
            'Cancel Patient',
            'cancel@example.com',
            Uuid::v4()->toRfc4122(),
            new \DateTimeImmutable()
        );
        $em->persist($appointment);

        $slot->setStatus('booked');
        $slot->setVersion(2);
        $em->flush();

        $query = <<<'GRAPHQL'
mutation Cancel($input: cancelAppointmentInput!) {
  cancelAppointment(input: $input) {
    appointmentId
      patientName
      slotId
      success
}
GRAPHQL;

        $response = $client->request('POST', '/api/graphql', [
            'json' => [
                'query' => $query,
                'variables' => [
                    'input' => [
                        'id' => $appointmentId,
                        'appointmentId' => $appointmentId,
                    ],
                ],
            ],
        ]);

        $this->assertResponseStatusCodeSame(200);
        $data = $response->toArray();
        $this->assertArrayNotHasKey('errors', $data, 'Cancel should not have errors: '.json_encode($data['errors'] ?? []));

        $em->clear();
        $updatedSlot = $em->find(DoctrineAppointmentSlot::class, $slotId);
        $this->assertSame('free', $updatedSlot->getStatus());

        $events = $em->getRepository(DoctrineAppointmentEvent::class)
            ->findBy(['appointmentId' => $appointmentId], ['recordedAt' => 'ASC']);
        $this->assertGreaterThanOrEqual(2, count($events));
        $this->assertSame('cancelled', end($events)->getType());
    }

    public function testAvailableSlotsQuery(): void
    {
        $client = $this->createClient();
        $container = static::getContainer();
        /** @var EntityManagerInterface $em */
        $em = $container->get(EntityManagerInterface::class);

        $physicianId = Uuid::v4()->toRfc4122();
        $physician = new DoctrinePhysician($physicianId, 'Dr. Slots', 'UTC');
        $em->persist($physician);

        $freeSlotId = Uuid::v4()->toRfc4122();
        $bookedSlotId = Uuid::v4()->toRfc4122();
        $start = new \DateTimeImmutable('2026-06-01 10:00:00 UTC');

        $em->persist(new DoctrineAppointmentSlot(
            $freeSlotId,
            $physicianId,
            $start,
            $start->modify('+30 minutes'),
            1,
            'free'
        ));
        $em->persist(new DoctrineAppointmentSlot(
            $bookedSlotId,
            $physicianId,
            $start->modify('+1 hour'),
            $start->modify('+90 minutes'),
            2,
            'booked'
        ));
        $em->flush();

        $query = <<<'GRAPHQL'
query AvailableSlots($physicianId: String!, $from: String!, $to: String!) {
  availableSlots(physicianId: $physicianId, from: $from, to: $to) {
    edges {
      node {
        id
        _id
        physicianId
        startTime
        endTime
        status
        version
      }
}
GRAPHQL;

        $response = $client->request('POST', '/api/graphql', [
            'json' => [
                'query' => $query,
                'variables' => [
                    'physicianId' => $physicianId,
                    'from' => $start->modify('-1 hour')->format(\DateTimeInterface::ATOM),
                    'to' => $start->modify('+3 hours')->format(\DateTimeInterface::ATOM),
                ],
            ],
        ]);

        $this->assertResponseStatusCodeSame(200);
        $data = $response->toArray();
        $this->assertArrayHasKey('data', $data);
        $slots = $data['data']['availableSlots']['edges'];
        $this->assertCount(1, $slots);
        $this->assertSame($freeSlotId, $slots[0]['node']['_id']);
        $this->assertSame('free', $slots[0]['node']['status']);
    }

    public function testAppointmentQuery(): void
    {
        $client = $this->createClient();
        $container = static::getContainer();
        /** @var EntityManagerInterface $em */
        $em = $container->get(EntityManagerInterface::class);

        $appointmentId = Uuid::v4()->toRfc4122();
        $slotId = Uuid::v4()->toRfc4122();
        $start = new \DateTimeImmutable('2026-06-01 10:00:00 UTC');

        $em->persist(new DoctrineAppointmentSlot(
            $slotId,
            Uuid::v4()->toRfc4122(),
            $start,
            $start->modify('+30 minutes'),
            2,
            'booked'
        ));
        $em->persist(new DoctrineAppointment(
            $appointmentId,
            $slotId,
            'Query Patient',
            'query@example.com',
            Uuid::v4()->toRfc4122(),
            $start
        ));
        $em->flush();

        $query = <<<'GRAPHQL'
query Appointment($id: ID!) {
  appointment(id: $id) {
    id
  }
}
GRAPHQL;

        $response = $client->request('POST', '/api/graphql', [
            'json' => [
                'query' => $query,
                'variables' => ['id' => $appointmentId],
            ],
        ]);

        $this->assertResponseStatusCodeSame(200);
        $data = $response->toArray();
        $this->assertArrayHasKey('data', $data);
        $appointment = $data['data']['appointment'];
        $this->assertNotNull($appointment);
        $this->assertSame($appointmentId, $appointment['id']);
    }

    public function testConflictsQuery(): void
    {
        $client = $this->createClient();
        $container = static::getContainer();
        /** @var EntityManagerInterface $em */
        $em = $container->get(EntityManagerInterface::class);

        $physicianId = Uuid::v4()->toRfc4122();
        $physician = new DoctrinePhysician($physicianId, 'Dr. Conflicts', 'UTC');
        $em->persist($physician);

        $slotA = Uuid::v4()->toRfc4122();
        $slotB = Uuid::v4()->toRfc4122();
        $start = new \DateTimeImmutable('2026-06-01 10:00:00 UTC');

        $em->persist(new DoctrineAppointmentSlot($slotA, $physicianId, $start, $start->modify('+30 minutes'), 2, 'booked'));
        $em->persist(new DoctrineAppointmentSlot($slotB, $physicianId, $start, $start->modify('+30 minutes'), 2, 'booked'));

        $appointmentA = Uuid::v4()->toRfc4122();
        $appointmentB = Uuid::v4()->toRfc4122();
        $conflictId = Uuid::v4()->toRfc4122();

        $em->persist(new DoctrineAppointment($appointmentA, $slotA, 'Patient A', 'a@example.com', Uuid::v4()->toRfc4122(), $start));
        $em->persist(new DoctrineAppointment($appointmentB, $slotB, 'Patient B', 'b@example.com', Uuid::v4()->toRfc4122(), $start));
        $em->persist(new DoctrineConflict($conflictId, $physicianId, $appointmentA, $appointmentB, $start, 'open'));
        $em->flush();

        $query = <<<'GRAPHQL'
query Conflicts($physicianId: String!, $status: String) {
  conflicts(physicianId: $physicianId, status: $status) {
    edges {
      node {
        id
        _id
        appointmentIdA
        appointmentIdB
        status
      }
}
GRAPHQL;

        $response = $client->request('POST', '/api/graphql', [
            'json' => [
                'query' => $query,
                'variables' => [
                    'physicianId' => $physicianId,
                    'status' => 'open',
                ],
            ],
        ]);

        $this->assertResponseStatusCodeSame(200);
        $data = $response->toArray();
        $this->assertArrayHasKey('data', $data);
        $conflicts = $data['data']['conflicts']['edges'];
        $this->assertCount(1, $conflicts);
        $this->assertSame($conflictId, $conflicts[0]['node']['_id']);
    }

    public function testAppointmentEventsQuery(): void
    {
        $client = $this->createClient();
        $container = static::getContainer();
        /** @var EntityManagerInterface $em */
        $em = $container->get(EntityManagerInterface::class);

        $appointmentId = Uuid::v4()->toRfc4122();
        $slotId = Uuid::v4()->toRfc4122();
        $start = new \DateTimeImmutable('2026-06-01 10:00:00 UTC');

        $em->persist(new DoctrineAppointmentSlot($slotId, Uuid::v4()->toRfc4122(), $start, $start->modify('+30 minutes'), 2, 'booked'));
        $em->persist(new DoctrineAppointment($appointmentId, $slotId, 'Events Patient', 'events@example.com', Uuid::v4()->toRfc4122(), $start));
        $em->persist(new DoctrineAppointmentEvent($appointmentId, 'created', ['slotId' => $slotId], $start));
        $em->flush();

        $query = <<<'GRAPHQL'
query AppointmentEvents($appointmentId: String!) {
  appointmentEvents(appointmentId: $appointmentId) {
    edges {
      node {
        id
        appointmentId
        type
        payload
        recordedAt
      }
}
GRAPHQL;

        $response = $client->request('POST', '/api/graphql', [
            'json' => [
                'query' => $query,
                'variables' => ['appointmentId' => $appointmentId],
            ],
        ]);

        $this->assertResponseStatusCodeSame(200);
        $data = $response->toArray();
        $this->assertArrayHasKey('data', $data);
        $events = $data['data']['appointmentEvents']['edges'];
        $this->assertCount(1, $events);
        $this->assertSame('created', $events[0]['node']['type']);
    }

    public function testBookingOverlappingSlotCreatesConflictAndEvents(): void
    {
        $client = $this->createClient();
        $container = static::getContainer();
        /** @var EntityManagerInterface $em */
        $em = $container->get(EntityManagerInterface::class);

        $physicianId = Uuid::v4()->toRfc4122();
        $physician = new DoctrinePhysician($physicianId, 'Dr. Overlap Test', 'UTC');
        $em->persist($physician);

        $start = new \DateTimeImmutable('+5 days 10:00:00 UTC');
        $end = new \DateTimeImmutable('+5 days 10:30:00 UTC');

        $existingSlotId = Uuid::v4()->toRfc4122();
        $existingSlot = new DoctrineAppointmentSlot($existingSlotId, $physicianId, $start, $end, 2, 'booked');
        $em->persist($existingSlot);

        $existingAppointmentId = Uuid::v4()->toRfc4122();
        $em->persist(new DoctrineAppointment(
            $existingAppointmentId,
            $existingSlotId,
            'Existing Patient',
            'existing@example.com',
            Uuid::v4()->toRfc4122(),
            new \DateTimeImmutable()
        ));

        $newSlotId = Uuid::v4()->toRfc4122();
        $newSlot = new DoctrineAppointmentSlot($newSlotId, $physicianId, $start, $end, 1, 'free');
        $em->persist($newSlot);

        $em->flush();
        $em->clear();

        $createdAppointmentId = Uuid::v4()->toRfc4122();
        $idempotencyKey = Uuid::v4()->toRfc4122();
        $bookQuery = <<<'GRAPHQL'
mutation Book($input: bookAppointmentInput!) {
  bookAppointment(input: $input) {
    appointmentId
      patientName
      slotId
      success
}
GRAPHQL;

        $bookResponse = $client->request('POST', '/api/graphql', [
            'json' => [
                'query' => $bookQuery,
                'variables' => [
                    'input' => [
                        'id' => $createdAppointmentId,
                        'physicianId' => $physicianId,
                        'slotId' => $newSlotId,
                        'patientName' => 'Overlap Patient',
                        'patientEmail' => 'overlap@example.com',
                        'idempotencyKey' => $idempotencyKey,
                        'expectedVersion' => 1,
                    ],
                ],
            ],
        ]);

        $this->assertResponseStatusCodeSame(200);
        $bookData = $bookResponse->toArray();
        $this->assertArrayNotHasKey('errors', $bookData, 'Booking should not have errors: '.json_encode($bookData['errors'] ?? []));

        $em->clear();
        $actualAppointmentId = $bookData['data']['bookAppointment']['appointment']['id'];

        $events = $em->getRepository(DoctrineAppointmentEvent::class)
            ->findBy(['appointmentId' => $actualAppointmentId], ['recordedAt' => 'ASC']);

        $eventTypes = array_map(static fn (DoctrineAppointmentEvent $e) => $e->getType(), $events);
        $this->assertContains('conflict_detected', $eventTypes);

        $conflicts = $em->getRepository(DoctrineConflict::class)
            ->createQueryBuilder('c')
            ->where('c.appointmentIdA = :idA OR c.appointmentIdB = :idA')
            ->setParameter('idA', $actualAppointmentId)
            ->getQuery()
            ->getResult();

        $this->assertNotEmpty($conflicts);
    }

    public function testResolveConflictMutation(): void
    {
        $client = $this->createClient();
        $container = static::getContainer();
        /** @var EntityManagerInterface $em */
        $em = $container->get(EntityManagerInterface::class);

        $physicianId = Uuid::v4()->toRfc4122();
        $em->persist(new DoctrinePhysician($physicianId, 'Dr. Resolve Test', 'UTC'));

        $slotId = Uuid::v4()->toRfc4122();
        $start = new \DateTimeImmutable('2026-06-01 10:00:00 UTC');
        $em->persist(new DoctrineAppointmentSlot($slotId, $physicianId, $start, $start->modify('+30 minutes'), 2, 'booked'));

        $appointmentA = Uuid::v4()->toRfc4122();
        $appointmentB = Uuid::v4()->toRfc4122();
        $em->persist(new DoctrineAppointment($appointmentA, $slotId, 'Patient A', 'a@example.com', Uuid::v4()->toRfc4122(), $start));
        $em->persist(new DoctrineAppointment($appointmentB, $slotId, 'Patient B', 'b@example.com', Uuid::v4()->toRfc4122(), $start));

        $conflictId = Uuid::v4()->toRfc4122();
        $conflict = new DoctrineConflict($conflictId, $physicianId, $appointmentA, $appointmentB, $start, 'open');
        $em->persist($conflict);
        $em->flush();
        $em->clear();

        $resolveQuery = <<<'GRAPHQL'
mutation Resolve($input: resolveDoctrineConflictInput!) {
  resolveDoctrineConflict(input: $input) {
    doctrineConflict {
      status
}
GRAPHQL;

        $response = $client->request('POST', '/api/graphql', [
            'json' => [
                'query' => $resolveQuery,
                'variables' => [
                    'input' => [
                        'id' => $conflictId,
                        'conflictId' => $conflictId,
                    ],
                ],
            ],
        ]);

        $this->assertResponseStatusCodeSame(200);
        $data = $response->toArray();
        $this->assertArrayHasKey('data', $data);
        $this->assertSame('resolved', $data['data']['resolveDoctrineConflict']['doctrineConflict']['status']);

        $em->clear();
        $resolvedConflict = $em->find(DoctrineConflict::class, $conflictId);
        $this->assertSame('resolved', $resolvedConflict->getStatus());
    }
}
