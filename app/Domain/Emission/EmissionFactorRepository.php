<?php

declare(strict_types=1);

namespace App\Domain\Emission;

use DateTimeImmutable;

interface EmissionFactorRepository
{
    /**
     * Fator vigente para o tipo de veículo na data: o de maior `validFrom`
     * que não seja posterior a ela. Nulo se nenhum estiver vigente.
     */
    public function effectiveFor(VehicleType $vehicleType, DateTimeImmutable $at): ?EmissionFactor;

    /**
     * Fatores vigentes na data, um por tipo de veículo (o legado não entra).
     *
     * @return EmissionFactor[]
     */
    public function effectiveAt(DateTimeImmutable $at): array;

    public function findById(string $id): ?EmissionFactor;
}
