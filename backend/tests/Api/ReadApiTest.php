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

final class ReadApiTest extends ApiTestCase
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

    public function testReadEndpointsReturnApplicationQueryResults(): void
    {
        $client = static::createClient();

        /** @var EntityManagerInterface $em */
        $em = static::getContainer()->get(EntityManagerInterface::class);

        $physicianId = Uuid::v4()->toRfc4122();
        $freeSlotId = Uuid::v4()->toRfc4122();
        $bookedSlotId = Uuid::v4()->toRfc4122();
        $secondBookedSlotId = Uuid::v4()->toRfc4122();
        $appointmentId = Uuid::v4()->toRfc4122();
        $secondAppointmentId = Uuid::v4()->toRfc4122();
        $conflictId = Uuid::v4()->toRfc4122();
        $start = new \DateTimeImmutable('2026-05-01 10:00:00 UTC');

        $em->persist(new DoctrinePhysician($physicianId, 'Dr. Read API', 'UTC'));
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
        $em->persist(new DoctrineAppointmentSlot(
            $secondBookedSlotId,
            $physicianId,
            $start->modify('+2 hours'),
            $start->modify('+150 minutes'),
            2,
            'booked'
        ));
        $em->persist(new DoctrineAppointment(
            $appointmentId,
            $bookedSlotId,
            'Read Patient',
            'read.patient@example.com',
            Uuid::v4()->toRfc4122(),
            $start
        ));
        $em->persist(new DoctrineAppointment(
            $secondAppointmentId,
            $secondBookedSlotId,
            'Second Patient',
            'second.patient@example.com',
            Uuid::v4()->toRfc4122(),
            $start
        ));
        $em->persist(new DoctrineAppointmentEvent(
            $appointmentId,
            'created',
            ['slotId' => $bookedSlotId, 'physicianId' => $physicianId],
            $start
        ));
        $em->persist(new DoctrineConflict(
            $conflictId,
            $physicianId,
            $appointmentId,
            $secondAppointmentId,
            $start,
            'open'
        ));
        $em->flush();

        $rangeQuery = http_build_query([
            'from' => $start->modify('-1 hour')->format(\DateTimeInterface::ATOM),
            'to' => $start->modify('+3 hours')->format(\DateTimeInterface::ATOM),
        ]);

        $availableSlotsResponse = $client->request('GET', sprintf('/api/physicians/%s/available-slots?%s', $physicianId, $rangeQuery));
        self::assertResponseStatusCodeSame(200);
        $availableSlotsData = $availableSlotsResponse->toArray();
        self::assertSame($freeSlotId, $availableSlotsData['slots'][0]['id']);
        self::assertCount(1, $availableSlotsData['slots']);

        $appointmentResponse = $client->request('GET', sprintf('/api/appointments/%s', $appointmentId));
        self::assertResponseStatusCodeSame(200);
        $appointmentData = $appointmentResponse->toArray();
        self::assertSame('Read Patient', $appointmentData['appointment']['patientName']);
        self::assertSame($bookedSlotId, $appointmentData['appointment']['slotId']);

        $eventsResponse = $client->request('GET', sprintf('/api/appointments/%s/events', $appointmentId));
        self::assertResponseStatusCodeSame(200);
        $eventsData = $eventsResponse->toArray();
        self::assertSame('created', $eventsData['events'][0]['type']);
        self::assertSame($physicianId, $eventsData['events'][0]['payload']['physicianId']);

        $conflictsResponse = $client->request('GET', sprintf('/api/conflicts?physicianId=%s&status=open', $physicianId));
        self::assertResponseStatusCodeSame(200);
        $conflictsData = $conflictsResponse->toArray();
        self::assertSame($conflictId, $conflictsData['conflicts'][0]['id']);
        self::assertSame($appointmentId, $conflictsData['conflicts'][0]['appointmentIdA']);
    }

    public function testAvailableSlotsRejectsInvalidRange(): void
    {
        $client = static::createClient();
        $physicianId = Uuid::v4()->toRfc4122();

        $client->request('GET', sprintf(
            '/api/physicians/%s/available-slots?from=2026-05-02T00:00:00%%2B00:00&to=2026-05-01T00:00:00%%2B00:00',
            $physicianId
        ));

        self::assertResponseStatusCodeSame(400);
    }
}
