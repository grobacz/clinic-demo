<?php

declare(strict_types=1);

namespace App\Infrastructure\ApiPlatform\Provider;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Application\Handler\GetAppointmentEventsHandler;
use App\Application\Query\GetAppointmentEventsQuery;
use App\Infrastructure\Persistence\Doctrine\Entity\DoctrineAppointmentEvent;

/**
 * @implements ProviderInterface<DoctrineAppointmentEvent>
 */
final class AppointmentEventsProvider implements ProviderInterface
{
    public function __construct(
        private GetAppointmentEventsHandler $getAppointmentEventsHandler
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        /** @var array{appointmentId?: mixed, from?: mixed, to?: mixed} $args */
        $args = $context['graphql_args'] ?? [];
        $appointmentId = $args['appointmentId'] ?? null;
        $from = isset($args['from']) && is_string($args['from']) ? new \DateTimeImmutable($args['from']) : null;
        $to = isset($args['to']) && is_string($args['to']) ? new \DateTimeImmutable($args['to']) : null;

        if (!is_string($appointmentId)) {
            throw new \InvalidArgumentException('Missing required argument: appointmentId');
        }

        $query = new GetAppointmentEventsQuery($appointmentId, $from, $to);
        $events = ($this->getAppointmentEventsHandler)($query);

        return $events;
    }
}
