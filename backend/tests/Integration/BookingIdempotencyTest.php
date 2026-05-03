<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Application\Command\BookAppointmentCommand;
use App\Application\Handler\BookAppointmentHandler;
use App\Domain\Exception\OptimisticLockException;
use App\Infrastructure\Persistence\Doctrine\Entity\DoctrineAppointment;
use App\Infrastructure\Persistence\Doctrine\Entity\DoctrineAppointmentSlot;
use App\Infrastructure\Persistence\Doctrine\Entity\DoctrinePhysician;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;

#[AllowMockObjectsWithoutExpectations]
final class BookingIdempotencyTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;
    private BookAppointmentHandler $handler;
    private \Redis $redis;

    protected function setUp(): void
    {
        self::bootKernel();

        $container = static::getContainer();

        /** @var EntityManagerInterface $entityManager */
        $entityManager = $container->get(EntityManagerInterface::class);
        $this->entityManager = $entityManager;

        /** @var BookAppointmentHandler $handler */
        $handler = $container->get(BookAppointmentHandler::class);
        $this->handler = $handler;

        /** @var \Redis $redis */
        $redis = $container->get(\Redis::class);
        $this->redis = $redis;
    }

    public function testIdempotencyReplayReturnsExistingAppointment(): void
    {
        [$physicianId, $slotId] = $this->seedFreeSlot('Dr. Idempotency Test');
        $idempotencyKey = Uuid::v4()->toRfc4122();
        $this->redis->del('idempotency:'.$idempotencyKey);

        $command = new BookAppointmentCommand(
            $physicianId,
            $slotId,
            'Replay Patient',
            'replay@example.com',
            $idempotencyKey,
            1
        );

        $first = ($this->handler)($command);
        $second = ($this->handler)($command);

        self::assertTrue($first->isSuccess());
        self::assertTrue($second->isSuccess());
        self::assertSame(
            $first->appointment()?->id()->toString(),
            $second->appointment()?->id()->toString()
        );
        self::assertSame(1, $this->countAppointmentsByIdempotencyKey($idempotencyKey));
    }

    public function testOptimisticLockFailureRollsBackAppointmentInsert(): void
    {
        [$physicianId, $slotId] = $this->seedFreeSlot('Dr. Rollback Test', version: 3);
        $idempotencyKey = Uuid::v4()->toRfc4122();
        $this->redis->del('idempotency:'.$idempotencyKey);

        $this->expectException(OptimisticLockException::class);

        try {
            ($this->handler)(new BookAppointmentCommand(
                $physicianId,
                $slotId,
                'Rollback Patient',
                'rollback@example.com',
                $idempotencyKey,
                1
            ));
        } finally {
            self::assertSame(0, $this->countAppointmentsByIdempotencyKey($idempotencyKey));
            self::assertFalse((bool) $this->redis->exists('idempotency:'.$idempotencyKey));
        }
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function seedFreeSlot(string $physicianName, int $version = 1): array
    {
        $physicianId = Uuid::v4()->toRfc4122();
        $slotId = Uuid::v4()->toRfc4122();

        $this->entityManager->persist(new DoctrinePhysician($physicianId, $physicianName, 'UTC'));
        $this->entityManager->persist(new DoctrineAppointmentSlot(
            $slotId,
            $physicianId,
            new \DateTimeImmutable('+2 days 10:00:00'),
            new \DateTimeImmutable('+2 days 10:30:00'),
            $version,
            'free'
        ));
        $this->entityManager->flush();
        $this->entityManager->clear();

        return [$physicianId, $slotId];
    }

    private function countAppointmentsByIdempotencyKey(string $idempotencyKey): int
    {
        return (int) $this->entityManager
            ->getRepository(DoctrineAppointment::class)
            ->createQueryBuilder('a')
            ->select('COUNT(a.id)')
            ->where('a.idempotencyKey = :key')
            ->setParameter('key', $idempotencyKey)
            ->getQuery()
            ->getSingleScalarResult();
    }
}
