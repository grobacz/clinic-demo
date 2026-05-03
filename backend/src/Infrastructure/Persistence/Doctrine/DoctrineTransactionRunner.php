<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine;

use App\Application\Transaction\TransactionRunner;
use Doctrine\ORM\EntityManagerInterface;

final class DoctrineTransactionRunner implements TransactionRunner
{
    public function __construct(
        private EntityManagerInterface $entityManager
    ) {
    }

    public function run(callable $operation): mixed
    {
        return $this->entityManager->wrapInTransaction($operation);
    }
}
