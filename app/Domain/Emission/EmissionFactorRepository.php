<?php

declare(strict_types=1);

namespace App\Domain\Emission;

use DateTimeImmutable;

interface EmissionFactorRepository
{
    public function effectiveFor(VehicleType $vehicleType, DateTimeImmutable $at): ?EmissionFactor;

    /** @return EmissionFactor[] */
    public function effectiveAt(DateTimeImmutable $at): array;

    public function findById(string $id): ?EmissionFactor;
}
