<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Persistence\Doctrine;

use App\Domain\Model\Appointment;
use App\Domain\Model\AppointmentId;
use App\Domain\Model\AppointmentSlot;
use App\Domain\Model\Email;
use App\Domain\Model\Patient;
use App\Domain\Model\PhysicianId;
use App\Domain\Model\SlotId;
use App\Domain\Model\TimeRange;
use App\Domain\Repository\AppointmentRepository;
use App\Domain\Repository\AppointmentSlotRepository;
use App\Infrastructure\Persistence\Doctrine\DefaultAvailabilityEngine;
use App\Infrastructure\Persistence\Doctrine\Entity\DoctrineAvailabilityException;
use App\Infrastructure\Persistence\Doctrine\Entity\DoctrineAvailabilityRule;
use App\Infrastructure\Persistence\Doctrine\Entity\DoctrinePhysician;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Query;
use PHPUnit\Framework\TestCase;

final class DefaultAvailabilityEngineTest extends TestCase
{
    private EntityManagerInterface $entityManager;
    private AppointmentRepository $appointmentRepository;
    private AppointmentSlotRepository $slotRepository;
    private DefaultAvailabilityEngine $engine;
    private PhysicianId $physicianId;

    protected function setUp(): void
    {
        $this->entityManager = $this->createMock(EntityManagerInterface::class);
        $this->appointmentRepository = $this->createMock(AppointmentRepository::class);
        $this->slotRepository = $this->createMock(AppointmentSlotRepository::class);
        $this->engine = new DefaultAvailabilityEngine(
            $this->entityManager,
            $this->appointmentRepository,
            $this->slotRepository
        );
        $this->physicianId = PhysicianId::generate();
    }

    public function testGeneratesSlotsForWeekdayRule(): void
    {
        $this->seedPhysician('UTC');
        $this->seedRules([
            $this->createRuleEntity(1, '09:00', '10:00'),
        ]);
        $this->seedExceptions([]);
        $this->appointmentRepository->method('findByPhysicianAndRange')->willReturn([]);

        $from = new \DateTimeImmutable('2024-06-03 00:00:00 UTC');
        $to = new \DateTimeImmutable('2024-06-09 23:59:59 UTC');

        $slots = $this->engine->generateSlots($this->physicianId, $from, $to);

        self::assertCount(1, $slots);
        self::assertSame('09:00', $slots[0]->start()->format('H:i'));
        self::assertSame('10:00', $slots[0]->end()->format('H:i'));
    }

    public function testGeneratesMultipleSlotsForMultipleRules(): void
    {
        $this->seedPhysician('UTC');
        $this->seedRules([
            $this->createRuleEntity(1, '09:00', '10:00'),
            $this->createRuleEntity(3, '14:00', '15:00'),
        ]);
        $this->seedExceptions([]);
        $this->appointmentRepository->method('findByPhysicianAndRange')->willReturn([]);

        $from = new \DateTimeImmutable('2024-06-03 00:00:00 UTC');
        $to = new \DateTimeImmutable('2024-06-09 23:59:59 UTC');

        $slots = $this->engine->generateSlots($this->physicianId, $from, $to);

        self::assertCount(2, $slots);
    }

    public function testExcludesSlotsOnUnavailableExceptionDates(): void
    {
        $this->seedPhysician('UTC');

        $exceptionDate = new \DateTimeImmutable('2024-06-03');
        $exception = $this->createExceptionEntity($exceptionDate, false, 'Holiday');

        $ruleQb = $this->createMock(QueryBuilder::class);
        $ruleQuery = $this->createMock(Query::class);
        $ruleQuery->method('getResult')->willReturn([
            $this->createRuleEntity(1, '09:00', '10:00'),
        ]);
        $ruleQb->method('getQuery')->willReturn($ruleQuery);
        $ruleQb->method('select')->willReturn($ruleQb);
        $ruleQb->method('from')->willReturn($ruleQb);
        $ruleQb->method('where')->willReturn($ruleQb);
        $ruleQb->method('andWhere')->willReturn($ruleQb);
        $ruleQb->method('setParameter')->willReturn($ruleQb);

        $exceptionQb = $this->createMock(QueryBuilder::class);
        $exceptionQuery = $this->createMock(Query::class);
        $exceptionQuery->method('getResult')->willReturn([$exception]);
        $exceptionQb->method('getQuery')->willReturn($exceptionQuery);
        $exceptionQb->method('select')->willReturn($exceptionQb);
        $exceptionQb->method('from')->willReturn($exceptionQb);
        $exceptionQb->method('where')->willReturn($exceptionQb);
        $exceptionQb->method('andWhere')->willReturn($exceptionQb);
        $exceptionQb->method('setParameter')->willReturn($exceptionQb);

        $this->entityManager->method('createQueryBuilder')
            ->willReturnOnConsecutiveCalls($ruleQb, $exceptionQb);
        $this->appointmentRepository->method('findByPhysicianAndRange')->willReturn([]);

        $from = new \DateTimeImmutable('2024-06-03 00:00:00 UTC');
        $to = new \DateTimeImmutable('2024-06-09 23:59:59 UTC');

        $slots = $this->engine->generateSlots($this->physicianId, $from, $to);

        self::assertCount(0, $slots);
    }

    public function testConvertsLocalTimeToUtcForNonUtcPhysician(): void
    {
        $this->seedPhysician('America/New_York');
        $this->seedRules([
            $this->createRuleEntity(1, '09:00', '10:00'),
        ]);
        $this->seedExceptions([]);
        $this->appointmentRepository->method('findByPhysicianAndRange')->willReturn([]);

        $from = new \DateTimeImmutable('2024-06-03 00:00:00 UTC');
        $to = new \DateTimeImmutable('2024-06-09 23:59:59 UTC');

        $slots = $this->engine->generateSlots($this->physicianId, $from, $to);

        self::assertCount(1, $slots);
        $slot = $slots[0];
        self::assertSame('13:00', $slot->start()->format('H:i'));
        self::assertSame('14:00', $slot->end()->format('H:i'));
    }

    public function testDstSpringForwardThrowsInvalidTimeRangeForGapTimes(): void
    {
        $this->seedPhysician('America/New_York');
        $this->seedRules([
            $this->createRuleEntity(7, '02:30', '03:30'),
        ]);
        $this->seedExceptions([]);
        $this->appointmentRepository->method('findByPhysicianAndRange')->willReturn([]);

        $from = new \DateTimeImmutable('2024-03-10 00:00:00 UTC');
        $to = new \DateTimeImmutable('2024-03-10 23:59:59 UTC');

        $this->expectException(\App\Domain\Exception\InvalidTimeRangeException::class);

        $this->engine->generateSlots($this->physicianId, $from, $to);
    }

    public function testHandlesDstFallBackCorrectly(): void
    {
        $this->seedPhysician('America/New_York');
        $this->seedRules([
            $this->createRuleEntity(7, '01:00', '02:00'),
        ]);
        $this->seedExceptions([]);
        $this->appointmentRepository->method('findByPhysicianAndRange')->willReturn([]);

        $from = new \DateTimeImmutable('2024-11-03 00:00:00 UTC');
        $to = new \DateTimeImmutable('2024-11-03 23:59:59 UTC');

        $slots = $this->engine->generateSlots($this->physicianId, $from, $to);

        self::assertCount(1, $slots);
    }

    public function testFiltersOutOccupiedSlots(): void
    {
        $this->seedPhysician('UTC');
        $slotStart = new \DateTimeImmutable('2024-06-03 09:00:00 UTC');
        $slotEnd = new \DateTimeImmutable('2024-06-03 10:00:00 UTC');

        $this->seedRules([
            $this->createRuleEntity(1, '09:00', '10:00'),
        ]);
        $this->seedExceptions([]);

        $existingSlot = new AppointmentSlot(
            SlotId::generate(),
            $this->physicianId,
            new TimeRange($slotStart, $slotEnd)
        );

        $appointment = new Appointment(
            AppointmentId::generate(),
            $existingSlot->id(),
            new Patient('Existing Patient', new Email('existing@example.com')),
            'key-1',
            new \DateTimeImmutable()
        );

        $this->appointmentRepository->method('findByPhysicianAndRange')->willReturn([$appointment]);
        $this->slotRepository->method('find')->willReturn($existingSlot);

        $from = new \DateTimeImmutable('2024-06-03 00:00:00 UTC');
        $to = new \DateTimeImmutable('2024-06-09 23:59:59 UTC');

        $slots = $this->engine->generateSlots($this->physicianId, $from, $to);

        self::assertCount(0, $slots);
    }

    public function testThrowsWhenPhysicianNotFound(): void
    {
        $this->entityManager->method('find')->willReturn(null);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/Physician .* not found/');

        $this->engine->generateSlots(
            $this->physicianId,
            new \DateTimeImmutable(),
            new \DateTimeImmutable('+1 week')
        );
    }

    public function testRespectsRuleValidityPeriod(): void
    {
        $this->seedPhysician('UTC');

        $qb = $this->createMock(QueryBuilder::class);
        $query = $this->createMock(Query::class);
        $query->method('getResult')->willReturn([]);
        $qb->method('getQuery')->willReturn($query);
        $qb->method('select')->willReturn($qb);
        $qb->method('from')->willReturn($qb);
        $qb->method('where')->willReturn($qb);
        $qb->method('andWhere')->willReturn($qb);
        $qb->method('setParameter')->willReturn($qb);

        $exceptionQb = $this->createMock(QueryBuilder::class);
        $exceptionQuery = $this->createMock(Query::class);
        $exceptionQuery->method('getResult')->willReturn([]);
        $exceptionQb->method('getQuery')->willReturn($exceptionQuery);
        $exceptionQb->method('select')->willReturn($exceptionQb);
        $exceptionQb->method('from')->willReturn($exceptionQb);
        $exceptionQb->method('where')->willReturn($exceptionQb);
        $exceptionQb->method('andWhere')->willReturn($exceptionQb);
        $exceptionQb->method('setParameter')->willReturn($exceptionQb);

        $this->entityManager->method('createQueryBuilder')
            ->willReturnOnConsecutiveCalls($qb, $exceptionQb);
        $this->appointmentRepository->method('findByPhysicianAndRange')->willReturn([]);

        $from = new \DateTimeImmutable('2024-06-03 00:00:00 UTC');
        $to = new \DateTimeImmutable('2024-06-09 23:59:59 UTC');

        $slots = $this->engine->generateSlots($this->physicianId, $from, $to);

        self::assertCount(0, $slots);
    }

    private function seedPhysician(string $timezone): void
    {
        $physician = new DoctrinePhysician(
            $this->physicianId->toString(),
            'Dr. Test',
            $timezone
        );
        $this->entityManager->method('find')
            ->willReturnCallback(function ($class, $id) use ($physician) {
                if ($class === DoctrinePhysician::class && $id === $this->physicianId->toString()) {
                    return $physician;
                }
                return null;
            });
    }

    /**
     * @param DoctrineAvailabilityRule[] $rules
     */
    private function seedRules(array $rules): void
    {
        $qb = $this->createMock(QueryBuilder::class);
        $query = $this->createMock(Query::class);
        $query->method('getResult')->willReturn($rules);
        $qb->method('getQuery')->willReturn($query);
        $qb->method('select')->willReturn($qb);
        $qb->method('from')->willReturn($qb);
        $qb->method('where')->willReturn($qb);
        $qb->method('andWhere')->willReturn($qb);
        $qb->method('setParameter')->willReturn($qb);

        $this->entityManager->method('createQueryBuilder')
            ->willReturnOnConsecutiveCalls($qb, $this->createExceptionQueryBuilder());
    }

    /**
     * @param DoctrineAvailabilityException[] $exceptions
     */
    private function seedExceptions(array $exceptions): void
    {
        $qb = $this->createMock(QueryBuilder::class);
        $query = $this->createMock(Query::class);
        $query->method('getResult')->willReturn($exceptions);
        $qb->method('getQuery')->willReturn($query);
        $qb->method('select')->willReturn($qb);
        $qb->method('from')->willReturn($qb);
        $qb->method('where')->willReturn($qb);
        $qb->method('andWhere')->willReturn($qb);
        $qb->method('setParameter')->willReturn($qb);

        $this->entityManager->method('createQueryBuilder')
            ->willReturnOnConsecutiveCalls($this->createRuleQueryBuilder(), $qb);
    }

    private function createRuleQueryBuilder(): QueryBuilder
    {
        $qb = $this->createMock(QueryBuilder::class);
        $query = $this->createMock(Query::class);
        $query->method('getResult')->willReturn([]);
        $qb->method('getQuery')->willReturn($query);
        $qb->method('select')->willReturn($qb);
        $qb->method('from')->willReturn($qb);
        $qb->method('where')->willReturn($qb);
        $qb->method('andWhere')->willReturn($qb);
        $qb->method('setParameter')->willReturn($qb);
        return $qb;
    }

    private function createExceptionQueryBuilder(): QueryBuilder
    {
        $qb = $this->createMock(QueryBuilder::class);
        $query = $this->createMock(Query::class);
        $query->method('getResult')->willReturn([]);
        $qb->method('getQuery')->willReturn($query);
        $qb->method('select')->willReturn($qb);
        $qb->method('from')->willReturn($qb);
        $qb->method('where')->willReturn($qb);
        $qb->method('andWhere')->willReturn($qb);
        $qb->method('setParameter')->willReturn($qb);
        return $qb;
    }

    private function createRuleEntity(int $dayOfWeek, string $startTime, string $endTime): DoctrineAvailabilityRule
    {
        $rule = new DoctrineAvailabilityRule(
            'rule-'.uniqid(),
            $this->physicianId->toString(),
            $dayOfWeek,
            $startTime,
            $endTime,
            new \DateTimeImmutable('2024-01-01'),
            null
        );
        return $rule;
    }

    private function createExceptionEntity(\DateTimeImmutable $date, bool $isAvailable, ?string $reason = null): DoctrineAvailabilityException
    {
        return new DoctrineAvailabilityException(
            'exc-'.uniqid(),
            $this->physicianId->toString(),
            $date,
            $isAvailable,
            $reason
        );
    }
}
