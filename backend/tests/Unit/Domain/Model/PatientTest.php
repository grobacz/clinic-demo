<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Model;

use App\Domain\Model\Email;
use App\Domain\Model\Patient;
use PHPUnit\Framework\TestCase;

final class PatientTest extends TestCase
{
    public function testCanCreatePatient(): void
    {
        $patient = new Patient('John Doe', new Email('john@example.com'));

        self::assertSame('John Doe', $patient->name());
        self::assertSame('john@example.com', $patient->email()->address());
    }

    public function testThrowsOnEmptyName(): void
    {
        $this->expectException(\DomainException::class);

        new Patient('  ', new Email('john@example.com'));
    }
}
