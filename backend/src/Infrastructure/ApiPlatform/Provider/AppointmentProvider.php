<?php

declare(strict_types=1);

namespace App\Infrastructure\ApiPlatform\Provider;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Application\Handler\GetAppointmentHandler;
use App\Application\Query\GetAppointmentQuery;
use App\Infrastructure\Persistence\Doctrine\Entity\DoctrineAppointment;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * @implements ProviderInterface<DoctrineAppointment>
 */
final class AppointmentProvider implements ProviderInterface
{
    public function __construct(
        private GetAppointmentHandler $getAppointmentHandler
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): DoctrineAppointment
    {
        $id = $uriVariables['id'] ?? null;

        if (!is_string($id)) {
            throw new \InvalidArgumentException('Missing appointment id');
        }

        $query = new GetAppointmentQuery($id);
        $domainAppointment = ($this->getAppointmentHandler)($query);

        if (!$domainAppointment) {
            throw new NotFoundHttpException('Appointment not found');
        }

        return DoctrineAppointment::fromDomain($domainAppointment);
    }
}
