<?php

declare(strict_types=1);

namespace App\Infrastructure\Redis;

use App\Application\Dto\BookingResult;
use App\Domain\Model\AppointmentId;
use App\Domain\Repository\IdempotencyStore as IdempotencyStoreInterface;
use App\Infrastructure\Persistence\Doctrine\Repository\AppointmentRepository;
use Redis;

final class RedisIdempotencyStore implements IdempotencyStoreInterface
{
    private const PREFIX = 'idempotency:';
    private const DEFAULT_TTL = 86400;

    public function __construct(
        private Redis $redis,
        private AppointmentRepository $appointmentRepository
    ) {
    }

    public function getResult(string $key): ?BookingResult
    {
        $data = $this->redis->get(self::PREFIX.$key);

        if (!is_string($data)) {
            return null;
        }

        $decoded = json_decode($data, true);
        if (!is_array($decoded)) {
            return null;
        }

        $success = $decoded['success'] ?? false;
        if (!is_bool($success)) {
            return null;
        }

        if ($success === false) {
            $error = is_string($decoded['error'] ?? null) ? $decoded['error'] : 'Unknown error';
            $currentVersion = is_int($decoded['currentVersion'] ?? null) ? $decoded['currentVersion'] : null;

            return BookingResult::failure($error, $currentVersion);
        }

        $appointmentId = $decoded['appointmentId'] ?? null;
        if (is_string($appointmentId)) {
            $appointment = $this->appointmentRepository->find(
                AppointmentId::fromString($appointmentId)
            );

            if ($appointment !== null) {
                return BookingResult::fromCached($appointment);
            }
        }

        return BookingResult::failure('Cached result expired');
    }

    public function storeResult(string $key, BookingResult $result, int $ttlSeconds = self::DEFAULT_TTL): void
    {
        $data = [
            'success' => $result->isSuccess(),
            'error' => $result->error(),
            'currentVersion' => $result->currentVersion(),
        ];

        if ($result->isSuccess() && $result->appointment() !== null) {
            $data['appointmentId'] = $result->appointment()->id()->toString();
        }

        $this->redis->setex(self::PREFIX.$key, $ttlSeconds, json_encode($data));
    }
}
