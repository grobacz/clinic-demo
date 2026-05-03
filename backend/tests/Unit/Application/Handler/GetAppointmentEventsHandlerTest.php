<?php

declare(strict_types=1);

namespace App\Tests\Unit\Application\Handler;

use App\Application\Handler\GetAppointmentEventsHandler;
use App\Application\Query\GetAppointmentEventsQuery;
use App\Domain\Event\AppointmentBooked;
use App\Domain\Model\Appointment;
use App\Domain\Model\AppointmentId;
use App\Domain\Model\Email;
use App\Domain\Model\Patient;
use App\Domain\Model\PhysicianId;
use App\Domain\Model\SlotId;
use App\Domain\Model\Version;
use App\Domain\Repository\EventStore;
use PHPUnit\Framework\TestCase;

final class GetAppointmentEventsHandlerTest extends TestCase
{
    public function testReturnsEventsFromStore(): void
    {
        $appointmentId = AppointmentId::generate();
        $expected = [
            new AppointmentBooked(
                new Appointment(
                    $appointmentId,
                    SlotId::generate(),
                    new Patient('John', new Email('john@example.com')),
                    'key',
                    new \DateTimeImmutable()
                ),
                PhysicianId::generate(),
                new Version(2)
            ),
        ];

        $store = $this->createMock(EventStore::class);
        $store->expects(self::once())
            ->method('streamFor')
            ->willReturn($expected);

        $handler = new GetAppointmentEventsHandler($store);
        $result = $handler(new GetAppointmentEventsQuery($appointmentId->toString()));

        self::assertSame($expected, $result);
    }
}
