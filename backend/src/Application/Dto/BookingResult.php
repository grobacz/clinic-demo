<?php

declare(strict_types=1);

namespace App\Application\Dto;

use App\Domain\Model\Appointment;

final readonly class BookingResult
{
    private function __construct(
        private bool $success,
        private ?Appointment $appointment,
        private ?string $error,
        private ?int $currentVersion
    ) {
    }

    public static function success(Appointment $appointment): self
    {
        return new self(true, $appointment, null, null);
    }

    public static function failure(string $error, ?int $currentVersion = null): self
    {
        return new self(false, null, $error, $currentVersion);
    }

    public static function fromCached(Appointment $appointment): self
    {
        return new self(true, $appointment, null, null);
    }

    public function isSuccess(): bool
    {
        return $this->success;
    }

    public function appointment(): ?Appointment
    {
        return $this->appointment;
    }

    public function error(): ?string
    {
        return $this->error;
    }

    public function currentVersion(): ?int
    {
        return $this->currentVersion;
    }
}
