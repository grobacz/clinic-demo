<?php

declare(strict_types=1);

namespace App\Tests\Unit\Application\Handler;

use App\Application\Handler\FindAvailableSlotsHandler;
use App\Application\Query\FindAvailableSlotsQuery;
use App\Domain\Model\AppointmentSlot;
use App\Domain\Model\PhysicianId;
use App\Domain\Model\SlotId;
use App\Domain\Model\SlotStatus;
use App\Domain\Model\TimeRange;
use App\Domain\Model\Version;
use App\Domain\Repository\AppointmentSlotRepository;
use PHPUnit\Framework\TestCase;

final class FindAvailableSlotsHandlerTest extends TestCase
{
    public function testReturnsOnlyFreeSlotsFromRepositoryRange(): void
    {
        $physicianId = PhysicianId::generate();
        $from = new \DateTimeImmutable('2024-01-01');
        $to = new \DateTimeImmutable('2024-01-07');
        $freeSlot = new AppointmentSlot(
            SlotId::generate(),
            $physicianId,
            new TimeRange(
                new \DateTimeImmutable('2024-01-01 10:00:00'),
                new \DateTimeImmutable('2024-01-01 11:00:00')
            )
        );

        $expectedSlots = [
            $freeSlot,
            new AppointmentSlot(
                SlotId::generate(),
                $physicianId,
                new TimeRange(
                    new \DateTimeImmutable('2024-01-01 11:00:00'),
                    new \DateTimeImmutable('2024-01-01 12:00:00')
                ),
                new Version(2),
                SlotStatus::BOOKED
            ),
        ];

        $repository = $this->createMock(AppointmentSlotRepository::class);
        $repository->expects(self::once())
            ->method('findByPhysicianAndRange')
            ->willReturn($expectedSlots);

        $handler = new FindAvailableSlotsHandler($repository);
        $result = $handler(new FindAvailableSlotsQuery($physicianId->toString(), $from, $to));

        self::assertSame([$freeSlot], $result);
    }
}
