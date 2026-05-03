<?php

declare(strict_types=1);

namespace App\Domain\Repository;

use App\Domain\Model\Physician;
use App\Domain\Model\PhysicianId;

interface PhysicianRepository
{
    public function save(Physician $physician): void;

    public function find(PhysicianId $id): ?Physician;

    /**
     * @return Physician[]
     */
    public function findAll(): array;
}
