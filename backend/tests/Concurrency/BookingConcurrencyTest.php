<?php

declare(strict_types=1);

namespace App\Tests\Concurrency;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;

final class BookingConcurrencyTest extends KernelTestCase
{
    private const BASE_URL = 'http://nginx';

    private \PDO $devDatabase;

    protected function setUp(): void
    {
        self::bootKernel();

        $this->devDatabase = new \PDO(
            'pgsql:host=postgres;port=5432;dbname=clinic',
            'app',
            'app',
            [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]
        );
    }

    public function testConcurrentBookingResultsInExactlyOneSuccess(): void
    {
        [$physicianId, $slotId] = $this->seedFreeSlot();

        $requests = [
            $this->createBookingCurlHandle($physicianId, $slotId, Uuid::v4()->toRfc4122(), 'Race A'),
            $this->createBookingCurlHandle($physicianId, $slotId, Uuid::v4()->toRfc4122(), 'Race B'),
        ];

        $multiHandle = curl_multi_init();
        foreach ($requests as $request) {
            curl_multi_add_handle($multiHandle, $request);
        }

        do {
            $status = curl_multi_exec($multiHandle, $active);
            if ($active) {
                curl_multi_select($multiHandle, 1.0);
            }
        } while ($active && $status === CURLM_OK);

        $responses = [];
        foreach ($requests as $request) {
            $body = curl_multi_getcontent($request);
            $httpStatus = curl_getinfo($request, CURLINFO_RESPONSE_CODE);
            $error = curl_error($request);

            curl_multi_remove_handle($multiHandle, $request);
            curl_close($request);

            self::assertSame('', $error);
            self::assertSame(200, $httpStatus, $body);

            $decoded = json_decode($body, true, flags: JSON_THROW_ON_ERROR);
            self::assertIsArray($decoded);
            $responses[] = $decoded;
        }

        curl_multi_close($multiHandle);

        $successes = array_filter(
            $responses,
            static fn (array $response): bool => isset($response['data']['bookAppointment']['id'])
        );
        $failures = array_filter(
            $responses,
            static fn (array $response): bool => isset($response['errors'])
        );

        self::assertCount(1, $successes, json_encode($responses, JSON_THROW_ON_ERROR));
        self::assertCount(1, $failures, json_encode($responses, JSON_THROW_ON_ERROR));
        self::assertSame(1, $this->countAppointmentsForSlot($slotId));
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function seedFreeSlot(): array
    {
        $physicianId = Uuid::v4()->toRfc4122();
        $slotId = Uuid::v4()->toRfc4122();

        $physician = $this->devDatabase->prepare(
            'INSERT INTO physician (id, name, timezone) VALUES (:id, :name, :timezone)'
        );
        $physician->execute([
            'id' => $physicianId,
            'name' => 'Dr. Race Test',
            'timezone' => 'UTC',
        ]);

        $slot = $this->devDatabase->prepare(
            'INSERT INTO appointment_slot (id, physician_id, start_time, end_time, version, status) VALUES (:id, :physicianId, :startTime, :endTime, :version, :status)'
        );
        $slot->execute([
            'id' => $slotId,
            'physicianId' => $physicianId,
            'startTime' => (new \DateTimeImmutable('+3 days 09:00:00'))->format(\DateTimeInterface::ATOM),
            'endTime' => (new \DateTimeImmutable('+3 days 09:30:00'))->format(\DateTimeInterface::ATOM),
            'version' => 1,
            'status' => 'free',
        ]);

        return [$physicianId, $slotId];
    }

    /**
     * @return \CurlHandle
     */
    private function createBookingCurlHandle(
        string $physicianId,
        string $slotId,
        string $idempotencyKey,
        string $patientName
    ): \CurlHandle {
        $query = <<<'GRAPHQL'
mutation Book($input: BookAppointmentInput!) {
  bookAppointment(input: $input) {
    id
  }
}
GRAPHQL;

        $body = json_encode([
            'query' => $query,
            'variables' => [
                'input' => [
                    'physicianId' => $physicianId,
                    'slotId' => $slotId,
                    'patientName' => $patientName,
                    'patientEmail' => strtolower(str_replace(' ', '.', $patientName)).'@example.com',
                    'idempotencyKey' => $idempotencyKey,
                    'expectedVersion' => 1,
                ],
            ],
        ], JSON_THROW_ON_ERROR);

        $handle = curl_init(self::BASE_URL.'/api/graphql');
        curl_setopt_array($handle, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
            ],
        ]);

        return $handle;
    }

    private function countAppointmentsForSlot(string $slotId): int
    {
        $statement = $this->devDatabase->prepare('SELECT COUNT(id) FROM appointment WHERE slot_id = :slotId');
        $statement->execute(['slotId' => $slotId]);

        return (int) $statement->fetchColumn();
    }
}
