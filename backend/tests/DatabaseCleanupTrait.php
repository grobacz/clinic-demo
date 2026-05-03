<?php

declare(strict_types=1);

namespace App\Tests;

use Doctrine\ORM\EntityManagerInterface;

trait DatabaseCleanupTrait
{
    private function truncateDatabase(): void
    {
        $container = static::getContainer();
        $entityManager = $container->get(EntityManagerInterface::class);
        $connection = $entityManager->getConnection();

        $connection->executeStatement('SET session_replication_role = replica;');

        $tables = [
            'appointment_event',
            'conflict',
            'appointment',
            'appointment_slot',
            'physician',
            'availability_exception',
            'availability_rule',
            'users',
        ];

        foreach ($tables as $table) {
            try {
                $connection->executeStatement(sprintf('TRUNCATE TABLE "%s" CASCADE;', $table));
            } catch (\Exception) {
            }
        }

        $connection->executeStatement('SET session_replication_role = DEFAULT;');
        $entityManager->clear();
    }
}
