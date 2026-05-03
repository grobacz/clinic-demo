<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Model;

use App\Domain\Model\Version;
use PHPUnit\Framework\TestCase;

final class VersionTest extends TestCase
{
    public function testCanCreateValidVersion(): void
    {
        $version = new Version(1);

        self::assertSame(1, $version->value());
    }

    public function testThrowsOnZero(): void
    {
        $this->expectException(\DomainException::class);

        new Version(0);
    }

    public function testThrowsOnNegative(): void
    {
        $this->expectException(\DomainException::class);

        new Version(-1);
    }

    public function testNextIncrementsValue(): void
    {
        $version = new Version(3);
        $next = $version->next();

        self::assertSame(4, $next->value());
        self::assertSame(3, $version->value()); // immutable
    }

    public function testEquals(): void
    {
        $a = new Version(5);
        $b = new Version(5);

        self::assertTrue($a->equals($b));
    }
}
