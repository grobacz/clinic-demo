<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Model;

use App\Domain\Exception\InvalidEmailException;
use App\Domain\Model\Email;
use PHPUnit\Framework\TestCase;

final class EmailTest extends TestCase
{
    public function testCanCreateValidEmail(): void
    {
        $email = new Email('john.doe@example.com');

        self::assertSame('john.doe@example.com', $email->address());
    }

    public function testThrowsOnInvalidEmail(): void
    {
        $this->expectException(InvalidEmailException::class);

        new Email('not-an-email');
    }

    public function testEqualsIsCaseInsensitive(): void
    {
        $a = new Email('John@Example.COM');
        $b = new Email('john@example.com');

        self::assertTrue($a->equals($b));
    }

    public function testNotEquals(): void
    {
        $a = new Email('john@example.com');
        $b = new Email('jane@example.com');

        self::assertFalse($a->equals($b));
    }

    public function testToString(): void
    {
        $email = new Email('test@example.com');

        self::assertSame('test@example.com', (string) $email);
    }
}
