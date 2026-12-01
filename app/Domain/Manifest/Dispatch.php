<?php

declare(strict_types=1);

namespace App\Domain\Manifest;

use App\Domain\Emission\EmissionFactor;
use DateTimeImmutable;

final readonly class Dispatch
{
    public function __construct(
        public DateTimeImmutable $at,
        public string $vehiclePlate,
        public EmissionFactor $emissionFactor,
        public ?string $vehicleId = null,
    ) {}
}
