<?php

declare(strict_types=1);

namespace App\Infrastructure\Controller;

use App\Application\Command\BookAppointmentCommand;
use App\Application\Handler\BookAppointmentHandler;
use App\Domain\Exception\OptimisticLockException;
use App\Infrastructure\Persistence\Doctrine\Entity\DoctrineAppointmentSlot;
use App\Infrastructure\Persistence\Doctrine\Entity\DoctrinePhysician;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;

/**
 * Simulation controller for demonstrating hard backend problems.
 * These endpoints are intended for demo/educational purposes only.
 */
final class SimulationController
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private BookAppointmentHandler $bookHandler,
    ) {
    }

    #[Route('/api/simulation/double-booking', name: 'api_simulation_double_booking', methods: ['POST'])]
    public function doubleBooking(Request $request): Response
    {
        $physicianId = $request->request->getString('physicianId');
        if ($physicianId === '') {
            return new JsonResponse(['error' => 'physicianId is required'], Response::HTTP_BAD_REQUEST);
        }

        $slotId = $request->request->getString('slotId');
        if ($slotId === '') {
            return new JsonResponse(['error' => 'slotId is required'], Response::HTTP_BAD_REQUEST);
        }

        $results = [];
        $errors = [];

        for ($i = 1; $i <= 2; $i++) {
            $idempotencyKey = 'sim-double-booking-'.bin2hex(random_bytes(8));

            try {
                $command = new BookAppointmentCommand(
                    $physicianId,
                    $slotId,
                    "Simulation Patient $i",
                    "sim$i@example.com",
                    $idempotencyKey,
                    1
                );

                $result = ($this->bookHandler)($command);

                if ($result->isSuccess()) {
                    $results[] = [
                        'attempt' => $i,
                        'status' => 'success',
                        'appointmentId' => $result->appointment()?->id()->toString(),
                    ];
                } else {
                    $results[] = [
                        'attempt' => $i,
                        'status' => 'failed',
                        'error' => $result->error(),
                    ];
                }
            } catch (OptimisticLockException $e) {
                $errors[] = [
                    'attempt' => $i,
                    'status' => 'optimistic_lock_failure',
                    'error' => $e->getMessage(),
                ];
            }
        }

        $successCount = count(array_filter($results, fn ($r) => $r['status'] === 'success'));

        return new JsonResponse([
            'scenario' => 'double_booking',
            'description' => 'Two sequential booking attempts for the same slot. The second should fail due to optimistic locking.',
            'results' => $results,
            'errors' => $errors,
            'summary' => [
                'total_attempts' => 2,
                'successful' => $successCount,
                'failed' => 2 - $successCount,
            ],
        ]);
    }

    #[Route('/api/simulation/conflict-injection', name: 'api_simulation_conflict_injection', methods: ['POST'])]
    public function conflictInjection(Request $request): Response
    {
        $physicianId = $request->request->getString('physicianId');
        if ($physicianId === '') {
            return new JsonResponse(['error' => 'physicianId is required'], Response::HTTP_BAD_REQUEST);
        }

        $startTime = $request->request->getString('startTime', '+1 day 10:00:00 UTC');
        $durationMinutes = $request->request->getInt('durationMinutes', 30);

        try {
            $start = new \DateTimeImmutable($startTime);
        } catch (\Exception $e) {
            return new JsonResponse(['error' => 'Invalid startTime: '.$e->getMessage()], Response::HTTP_BAD_REQUEST);
        }

        $end = $start->modify("+$durationMinutes minutes");

        $slot1Id = Uuid::v4()->toRfc4122();
        $slot2Id = Uuid::v4()->toRfc4122();

        $slot1 = new DoctrineAppointmentSlot($slot1Id, $physicianId, $start, $end, 1, 'free');
        $slot2 = new DoctrineAppointmentSlot($slot2Id, $physicianId, $start, $end, 1, 'free');

        $this->entityManager->persist($slot1);
        $this->entityManager->persist($slot2);
        $this->entityManager->flush();
        $this->entityManager->clear();

        $results = [];

        $idempotencyKey1 = 'sim-conflict-1-'.bin2hex(random_bytes(8));
        $command1 = new BookAppointmentCommand(
            $physicianId,
            $slot1Id,
            'Conflict Patient A',
            'conflict-a@example.com',
            $idempotencyKey1,
            1
        );

        $result1 = ($this->bookHandler)($command1);
        $results[] = [
            'slot' => 'slot1',
            'status' => $result1->isSuccess() ? 'success' : 'failed',
            'appointmentId' => $result1->appointment()?->id()->toString(),
        ];

        $this->entityManager->clear();

        $idempotencyKey2 = 'sim-conflict-2-'.bin2hex(random_bytes(8));
        $command2 = new BookAppointmentCommand(
            $physicianId,
            $slot2Id,
            'Conflict Patient B',
            'conflict-b@example.com',
            $idempotencyKey2,
            1
        );

        $result2 = ($this->bookHandler)($command2);
        $results[] = [
            'slot' => 'slot2',
            'status' => $result2->isSuccess() ? 'success' : 'failed',
            'appointmentId' => $result2->appointment()?->id()->toString(),
        ];

        return new JsonResponse([
            'scenario' => 'conflict_injection',
            'description' => 'Two overlapping slots are booked for the same physician. A conflict should be detected when the second booking overlaps with the first.',
            'physicianId' => $physicianId,
            'slot1Id' => $slot1Id,
            'slot2Id' => $slot2Id,
            'timeRange' => [
                'start' => $start->format(\DateTimeInterface::ATOM),
                'end' => $end->format(\DateTimeInterface::ATOM),
            ],
            'results' => $results,
        ]);
    }

    #[Route('/api/simulation/dst-transition', name: 'api_simulation_dst_transition', methods: ['GET'])]
    public function dstTransition(Request $request): Response
    {
        $timezone = $request->query->getString('timezone', 'America/New_York');
        $year = $request->query->getInt('year', 2026);

        $springForward = $this->findDstSpringForward($timezone, $year);
        $fallBack = $this->findDstFallBack($timezone, $year);

        $slots = [];

        if ($springForward !== null) {
            $gapStart = $springForward;
            $gapEnd = $springForward->modify('+1 hour');

            $slots[] = [
                'type' => 'dst_gap',
                'description' => 'This slot falls in the DST spring-forward gap and should be skipped',
                'localTime' => $gapStart->format('Y-m-d H:i:s'),
                'utcTime' => $gapStart->setTimezone(new \DateTimeZone('UTC'))->format(\DateTimeInterface::ATOM),
                'exists' => false,
            ];

            $validSlotBefore = $springForward->modify('-30 minutes');
            $slots[] = [
                'type' => 'valid_before_gap',
                'description' => 'Valid slot before DST transition',
                'localTime' => $validSlotBefore->format('Y-m-d H:i:s'),
                'utcTime' => $validSlotBefore->setTimezone(new \DateTimeZone('UTC'))->format(\DateTimeInterface::ATOM),
                'exists' => true,
            ];

            $validSlotAfter = $springForward->modify('+2 hours');
            $slots[] = [
                'type' => 'valid_after_gap',
                'description' => 'Valid slot after DST transition',
                'localTime' => $validSlotAfter->format('Y-m-d H:i:s'),
                'utcTime' => $validSlotAfter->setTimezone(new \DateTimeZone('UTC'))->format(\DateTimeInterface::ATOM),
                'exists' => true,
            ];
        }

        return new JsonResponse([
            'scenario' => 'dst_transition',
            'description' => 'Demonstrates how the availability engine handles DST transitions. Slots in the spring-forward gap are skipped.',
            'timezone' => $timezone,
            'year' => $year,
            'springForward' => $springForward?->format(\DateTimeInterface::ATOM),
            'fallBack' => $fallBack?->format(\DateTimeInterface::ATOM),
            'slotExamples' => $slots,
        ]);
    }

    #[Route('/api/simulation/idempotency-replay', name: 'api_simulation_idempotency_replay', methods: ['POST'])]
    public function idempotencyReplay(Request $request): Response
    {
        $physicianId = $request->request->getString('physicianId');
        $slotId = $request->request->getString('slotId');

        if ($physicianId === '' || $slotId === '') {
            return new JsonResponse(['error' => 'physicianId and slotId are required'], Response::HTTP_BAD_REQUEST);
        }

        $idempotencyKey = 'sim-idempotency-'.bin2hex(random_bytes(8));
        $results = [];

        for ($i = 1; $i <= 3; $i++) {
            try {
                $command = new BookAppointmentCommand(
                    $physicianId,
                    $slotId,
                    'Idempotency Patient',
                    'idempotency@example.com',
                    $idempotencyKey,
                    1
                );

                $result = ($this->bookHandler)($command);

                $results[] = [
                    'attempt' => $i,
                    'status' => $result->isSuccess() ? 'success' : 'failed',
                    'appointmentId' => $result->appointment()?->id()->toString(),
                    'isReplay' => $i > 1,
                ];
            } catch (\Exception $e) {
                $results[] = [
                    'attempt' => $i,
                    'status' => 'error',
                    'error' => $e->getMessage(),
                    'isReplay' => $i > 1,
                ];
            }
        }

        $appointmentIds = array_unique(array_filter(
            array_map(fn ($r) => $r['appointmentId'] ?? null, $results)
        ));

        return new JsonResponse([
            'scenario' => 'idempotency_replay',
            'description' => 'Same idempotency key sent 3 times. All should return the same appointment (or fail after the first).',
            'idempotencyKey' => $idempotencyKey,
            'results' => $results,
            'uniqueAppointmentIds' => count($appointmentIds),
            'isIdempotent' => count($appointmentIds) <= 1,
        ]);
    }

    #[Route('/api/simulation/cross-client-race', name: 'api_simulation_cross_client_race', methods: ['POST'])]
    public function crossClientRace(Request $request): Response
    {
        $physicianId = $request->request->getString('physicianId');
        $slotId = $request->request->getString('slotId');

        if ($physicianId === '' || $slotId === '') {
            return new JsonResponse(['error' => 'physicianId and slotId are required'], Response::HTTP_BAD_REQUEST);
        }

        $webResult = null;
        $mobileResult = null;
        $webError = null;
        $mobileError = null;

        try {
            $webCommand = new BookAppointmentCommand(
                $physicianId,
                $slotId,
                'Web Client Patient',
                'web@example.com',
                'sim-race-web-'.bin2hex(random_bytes(8)),
                1
            );
            $webResult = ($this->bookHandler)($webCommand);
        } catch (OptimisticLockException $e) {
            $webError = $e->getMessage();
        }

        try {
            $mobileCommand = new BookAppointmentCommand(
                $physicianId,
                $slotId,
                'Mobile Client Patient',
                'mobile@example.com',
                'sim-race-mobile-'.bin2hex(random_bytes(8)),
                1
            );
            $mobileResult = ($this->bookHandler)($mobileCommand);
        } catch (OptimisticLockException $e) {
            $mobileError = $e->getMessage();
        }

        $webSuccess = $webResult !== null && $webResult->isSuccess();
        $mobileSuccess = $mobileResult !== null && $mobileResult->isSuccess();

        return new JsonResponse([
            'scenario' => 'cross_client_race',
            'description' => 'Simulates web and mobile clients booking the same slot simultaneously. Only one should succeed.',
            'webClient' => [
                'status' => $webError !== null ? 'optimistic_lock_failure' : ($webSuccess ? 'success' : 'failed'),
                'appointmentId' => $webResult?->appointment()?->id()->toString(),
                'error' => $webError,
            ],
            'mobileClient' => [
                'status' => $mobileError !== null ? 'optimistic_lock_failure' : ($mobileSuccess ? 'success' : 'failed'),
                'appointmentId' => $mobileResult?->appointment()?->id()->toString(),
                'error' => $mobileError,
            ],
            'summary' => [
                'exactly_one_succeeded' => ($webSuccess && !$mobileSuccess) || (!$webSuccess && $mobileSuccess),
                'both_failed' => !$webSuccess && !$mobileSuccess,
                'both_succeeded' => $webSuccess && $mobileSuccess,
            ],
        ]);
    }

    #[Route('/api/simulation/setup-physician', name: 'api_simulation_setup_physician', methods: ['POST'])]
    public function setupPhysician(Request $request): Response
    {
        $name = $request->request->getString('name', 'Dr. Simulation Test');
        $timezone = $request->request->getString('timezone', 'UTC');
        $slotCount = $request->request->getInt('slotCount', 5);
        $startHour = $request->request->getInt('startHour', 9);

        $physicianId = Uuid::v4()->toRfc4122();
        $physician = new DoctrinePhysician($physicianId, $name, $timezone);
        $this->entityManager->persist($physician);

        $slots = [];
        for ($i = 0; $i < $slotCount; $i++) {
            $slotId = Uuid::v4()->toRfc4122();
            $start = new \DateTimeImmutable(sprintf('+1 day %02d:%02d:00 UTC', $startHour + $i, 0));
            $end = $start->modify('+30 minutes');

            $slot = new DoctrineAppointmentSlot($slotId, $physicianId, $start, $end, 1, 'free');
            $this->entityManager->persist($slot);
            $slots[] = [
                'slotId' => $slotId,
                'startTime' => $start->format(\DateTimeInterface::ATOM),
                'endTime' => $end->format(\DateTimeInterface::ATOM),
            ];
        }

        $this->entityManager->flush();

        return new JsonResponse([
            'physicianId' => $physicianId,
            'name' => $name,
            'timezone' => $timezone,
            'slots' => $slots,
            'description' => 'Use this physicianId and slotIds for simulation endpoints.',
        ]);
    }

    private function findDstSpringForward(string $timezone, int $year): ?\DateTimeImmutable
    {
        $tz = new \DateTimeZone($timezone);
        $timestampBegin = mktime(0, 0, 0, 1, 1, $year);
        $timestampEnd = mktime(0, 0, 0, 12, 31, $year);

        if ($timestampBegin === false || $timestampEnd === false) {
            return null;
        }

        $transitions = $tz->getTransitions($timestampBegin, $timestampEnd);

        foreach ($transitions as $transition) {
            if ($transition['isdst'] && $transition['offset'] > 0) {
                $dt = new \DateTimeImmutable($transition['time']);
                if ($dt->format('Y') === (string) $year) {
                    return $dt;
                }
            }
        }

        return null;
    }

    private function findDstFallBack(string $timezone, int $year): ?\DateTimeImmutable
    {
        $tz = new \DateTimeZone($timezone);
        $timestampBegin = mktime(0, 0, 0, 7, 1, $year);
        $timestampEnd = mktime(0, 0, 0, 12, 31, $year);

        if ($timestampBegin === false || $timestampEnd === false) {
            return null;
        }

        $transitions = $tz->getTransitions($timestampBegin, $timestampEnd);

        foreach ($transitions as $transition) {
            if (!$transition['isdst'] && isset($transitions[array_search($transition, $transitions, true) - 1])) {
                $prevIndex = array_search($transition, $transitions, true) - 1;
                if ($transitions[$prevIndex]['isdst']) {
                    $dt = new \DateTimeImmutable($transition['time']);
                    if ($dt->format('Y') === (string) $year) {
                        return $dt;
                    }
                }
            }
        }

        return null;
    }
}
