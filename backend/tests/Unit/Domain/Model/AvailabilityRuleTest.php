<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Model;

use App\Domain\Model\AvailabilityRule;
use App\Domain\Model\PhysicianId;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AvailabilityRuleTest extends TestCase
{
    public function testCanCreateValidRule(): void
    {
        $physicianId = PhysicianId::generate();
        $validFrom = new \DateTimeImmutable('2024-01-01');

        $rule = new AvailabilityRule(
            'rule-1',
            $physicianId,
            1,
            '09:00',
            '17:00',
            $validFrom
        );

        self::assertSame('rule-1', $rule->id());
        self::assertTrue($rule->physicianId()->equals($physicianId));
        self::assertSame(1, $rule->dayOfWeek());
        self::assertSame('09:00', $rule->startTime());
        self::assertSame('17:00', $rule->endTime());
        self::assertSame($validFrom, $rule->validFrom());
        self::assertNull($rule->validTo());
    }

    public function testCanCreateRuleWithValidTo(): void
    {
        $validFrom = new \DateTimeImmutable('2024-01-01');
        $validTo = new \DateTimeImmutable('2024-12-31');

        $rule = new AvailabilityRule(
            'rule-2',
            PhysicianId::generate(),
            3,
            '08:00',
            '12:00',
            $validFrom,
            $validTo
        );

        self::assertSame($validTo, $rule->validTo());
    }

    public function testThrowsOnDayOfWeekLessThanOne(): void
    {
        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('Day of week must be between 1 and 7.');

        new AvailabilityRule(
            'rule-3',
            PhysicianId::generate(),
            0,
            '09:00',
            '17:00',
            new \DateTimeImmutable()
        );
    }

    public function testThrowsOnDayOfWeekGreaterThanSeven(): void
    {
        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('Day of week must be between 1 and 7.');

        new AvailabilityRule(
            'rule-4',
            PhysicianId::generate(),
            8,
            '09:00',
            '17:00',
            new \DateTimeImmutable()
        );
    }

    /**
     * @return list<array{int}>
     */
    public static function validDayOfWeekProvider(): array
    {
        return [[1], [2], [3], [4], [5], [6], [7]];
    }

    #[DataProvider('validDayOfWeekProvider')]
    public function testAcceptsValidDayOfWeek(int $dayOfWeek): void
    {
        $rule = new AvailabilityRule(
            'rule-5',
            PhysicianId::generate(),
            $dayOfWeek,
            '09:00',
            '17:00',
            new \DateTimeImmutable()
        );

        self::assertSame($dayOfWeek, $rule->dayOfWeek());
    }
}
