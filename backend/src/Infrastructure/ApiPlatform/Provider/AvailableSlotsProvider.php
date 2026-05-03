<?php

declare(strict_types=1);

namespace App\Infrastructure\ApiPlatform\Provider;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Application\Handler\FindAvailableSlotsHandler;
use App\Application\Query\FindAvailableSlotsQuery;
use App\Infrastructure\Persistence\Doctrine\Entity\DoctrineAppointmentSlot;

/**
 * @implements ProviderInterface<DoctrineAppointmentSlot>
 */
final class AvailableSlotsProvider implements ProviderInterface
{
    public function __construct(
        private FindAvailableSlotsHandler $findAvailableSlotsHandler
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        /** @var array{physicianId?: mixed, from?: mixed, to?: mixed} $args */
        $args = $context['graphql_args'] ?? [];
        $physicianId = $args['physicianId'] ?? null;
        $from = isset($args['from']) && is_string($args['from']) ? new \DateTimeImmutable($args['from']) : null;
        $to = isset($args['to']) && is_string($args['to']) ? new \DateTimeImmutable($args['to']) : null;

        if (!is_string($physicianId) || !$from || !$to) {
            throw new \InvalidArgumentException('Missing required arguments: physicianId, from, to');
        }

        $query = new FindAvailableSlotsQuery($physicianId, $from, $to);
        $domainSlots = ($this->findAvailableSlotsHandler)($query);

        return array_map(
            static fn ($domainSlot) => DoctrineAppointmentSlot::fromDomain($domainSlot),
            $domainSlots
        );
    }
}
