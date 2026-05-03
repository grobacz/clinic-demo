<?php

declare(strict_types=1);

namespace App\Infrastructure\ApiPlatform\Processor;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Application\Command\CancelAppointmentCommand;
use App\Application\Handler\CancelAppointmentHandler;
use App\Domain\Model\AppointmentId;
use App\Infrastructure\ApiPlatform\Input\CancelAppointmentInput;
use App\Infrastructure\ApiPlatform\Resource\BookAppointmentOutput;
use App\Infrastructure\Persistence\Doctrine\Repository\AppointmentRepository;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * @implements ProcessorInterface<CancelAppointmentInput, BookAppointmentOutput>
 */
final class CancelAppointmentProcessor implements ProcessorInterface
{
    public function __construct(
        private CancelAppointmentHandler $handler,
        private AppointmentRepository $appointmentRepository
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): BookAppointmentOutput
    {
        /** @var CancelAppointmentInput $data */
        $appointment = $this->appointmentRepository->find(
            AppointmentId::fromString($data->appointmentId)
        );

        if ($appointment === null) {
            throw new NotFoundHttpException('Appointment not found.');
        }

        ($this->handler)(new CancelAppointmentCommand($data->appointmentId));

        $refreshed = $this->appointmentRepository->find(
            AppointmentId::fromString($data->appointmentId)
        );

        if ($refreshed === null) {
            throw new NotFoundHttpException('Appointment not found after cancellation.');
        }

        return BookAppointmentOutput::success(
            $refreshed->id()->toString(),
            $refreshed->patient()->name(),
            $refreshed->patient()->email()->address(),
            $refreshed->slotId()->toString(),
        );
    }
}
