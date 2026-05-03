<?php

declare(strict_types=1);

namespace App\Tests\Unit\Application\Handler;

use App\Application\Handler\GetConflictsHandler;
use App\Application\Query\GetConflictsQuery;
use App\Domain\Model\AppointmentId;
use App\Domain\Model\Conflict;
use App\Domain\Model\ConflictId;
use App\Domain\Model\PhysicianId;
use App\Domain\Repository\ConflictRepository;
use PHPUnit\Framework\TestCase;

final class GetConflictsHandlerTest extends TestCase
{
    public function testReturnsConflictsByPhysicianAndStatus(): void
    {
        $physicianId = PhysicianId::generate();
        $expected = [
            new Conflict(ConflictId::generate(), $physicianId, AppointmentId::generate(), AppointmentId::generate(), new \DateTimeImmutable()),
        ];

        $repository = $this->createMock(ConflictRepository::class);
        $repository->expects(self::once())
            ->method('findByPhysicianAndStatus')
            ->with($physicianId, 'open')
            ->willReturn($expected);

        $handler = new GetConflictsHandler($repository);
        $result = $handler(new GetConflictsQuery($physicianId->toString(), 'open'));

        self::assertSame($expected, $result);
    }

    public function testReturnsEmptyWhenNoPhysicianId(): void
    {
        $repository = $this->createMock(ConflictRepository::class);
        $repository->expects(self::never())->method('findByPhysicianAndStatus');

        $handler = new GetConflictsHandler($repository);
        $result = $handler(new GetConflictsQuery());

        self::assertEmpty($result);
    }
}
