<?php

declare(strict_types=1);

namespace App\Tests\Unit\Application\Handler;

use App\Application\Handler\GetAppointmentHandler;
use App\Application\Query\GetAppointmentQuery;
use App\Domain\Model\Appointment;
use App\Domain\Model\AppointmentId;
use App\Domain\Model\Email;
use App\Domain\Model\Patient;
use App\Domain\Model\SlotId;
use App\Domain\Repository\AppointmentRepository;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
final class GetAppointmentHandlerTest extends TestCase
{
    public function testReturnsAppointmentWhenFound(): void
    {
        $appointment = new Appointment(
            AppointmentId::generate(),
            SlotId::generate(),
            new Patient('John Doe', new Email('john@example.com')),
            'key-123',
            new \DateTimeImmutable()
        );

        $repository = $this->createMock(AppointmentRepository::class);
        $repository->method('find')->willReturn($appointment);

        $handler = new GetAppointmentHandler($repository);
        $result = $handler(new GetAppointmentQuery($appointment->id()->toString()));

        self::assertSame($appointment, $result);
    }

    public function testReturnsNullWhenNotFound(): void
    {
        $repository = $this->createMock(AppointmentRepository::class);
        $repository->method('find')->willReturn(null);

        $handler = new GetAppointmentHandler($repository);
        $result = $handler(new GetAppointmentQuery(AppointmentId::generate()->toString()));

        self::assertNull($result);
    }
}
