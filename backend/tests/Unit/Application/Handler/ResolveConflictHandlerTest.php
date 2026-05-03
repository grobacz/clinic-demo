<?php

declare(strict_types=1);

namespace App\Tests\Unit\Application\Handler;

use App\Application\Command\ResolveConflictCommand;
use App\Application\Handler\ResolveConflictHandler;
use App\Domain\Model\AppointmentId;
use App\Domain\Model\Conflict;
use App\Domain\Model\ConflictId;
use App\Domain\Model\PhysicianId;
use App\Domain\Repository\ConflictRepository;
use PHPUnit\Framework\TestCase;

final class ResolveConflictHandlerTest extends TestCase
{
    public function testResolvesExistingConflict(): void
    {
        $conflictId = ConflictId::generate();
        $conflict = new Conflict(
            $conflictId,
            PhysicianId::generate(),
            AppointmentId::generate(),
            AppointmentId::generate(),
            new \DateTimeImmutable()
        );

        $repository = $this->createMock(ConflictRepository::class);
        $repository->method('find')->with($conflictId)->willReturn($conflict);
        $repository->expects(self::once())->method('save')->with(self::callback(function ($saved) {
            return $saved->status() === 'resolved';
        }));

        $handler = new ResolveConflictHandler($repository);

        $command = new ResolveConflictCommand($conflictId->toString());
        ($handler)($command);
    }

    public function testThrowsWhenConflictNotFound(): void
    {
        $repository = $this->createMock(ConflictRepository::class);
        $repository->method('find')->willReturn(null);

        $handler = new ResolveConflictHandler($repository);

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('Conflict not found.');

        $command = new ResolveConflictCommand(ConflictId::generate()->toString());
        ($handler)($command);
    }
}
