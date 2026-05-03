<?php

declare(strict_types=1);

namespace App\Infrastructure\ApiPlatform\Processor;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Application\Command\BookAppointmentCommand;
use App\Application\Handler\BookAppointmentHandler;
use App\Domain\Exception\OptimisticLockException;
use App\Infrastructure\ApiPlatform\Input\BookAppointmentInput;
use App\Infrastructure\ApiPlatform\Resource\BookAppointmentOutput;
use App\Infrastructure\Persistence\Doctrine\Repository\AppointmentSlotRepository;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * @implements ProcessorInterface<BookAppointmentInput, BookAppointmentOutput>
 */
final class BookAppointmentProcessor implements ProcessorInterface
{
    public function __construct(
        private BookAppointmentHandler $handler,
        private AppointmentSlotRepository $slotRepository
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): BookAppointmentOutput
    {
        /** @var BookAppointmentInput $data */
        $command = new BookAppointmentCommand(
            $data->physicianId,
            $data->slotId,
            $data->patientName,
            $data->patientEmail,
            $data->idempotencyKey,
            $data->expectedVersion
        );

        try {
            $result = ($this->handler)($command);
        } catch (OptimisticLockException $e) {
            $slot = $this->slotRepository->find(
                \App\Domain\Model\SlotId::fromString($data->slotId)
            );
            $version = $slot !== null ? $slot->version()->value() : 0;

            throw new ConflictHttpException(
                sprintf('Slot was modified by another transaction. Current version: %d', $version),
                $e
            );
        }

        if (!$result->isSuccess()) {
            $version = $result->currentVersion();
            $message = $result->error() ?? 'Booking failed.';
            if ($version !== null) {
                $message .= sprintf(' Current version: %d', $version);
            }

            throw new BadRequestHttpException($message);
        }

        $appointment = $result->appointment();
        if ($appointment === null) {
            throw new BadRequestHttpException('Booking failed: no appointment returned.');
        }

        return BookAppointmentOutput::success(
            $appointment->id()->toString(),
            $appointment->patient()->name(),
            $appointment->patient()->email()->address(),
            $appointment->slotId()->toString(),
        );
    }
}
