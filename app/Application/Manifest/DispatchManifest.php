<?php

declare(strict_types=1);

namespace App\Application\Manifest;

use App\Application\Shared\Clock;
use App\Domain\Emission\EmissionFactorRepository;
use App\Domain\Emission\VehicleType;
use App\Domain\Manifest\Manifest;
use App\Domain\Manifest\ManifestRepository;
use App\Domain\Shared\Actor;
use App\Domain\Shared\DomainRuleViolationException;

final readonly class DispatchManifest
{
    public function __construct(
        private ManifestRepository $manifests,
        private VisibleManifests $visible,
        private EmissionFactorRepository $emissionFactors,
        private Clock $clock,
    ) {}

    public function handle(Actor $by, string $manifestId, string $vehiclePlate, VehicleType $vehicleType): Manifest
    {
        $manifest = $this->visible->get($by, $manifestId);

        $now = $this->clock->now();
        $factor = $this->emissionFactors->effectiveFor($vehicleType, $now)
            ?? throw new DomainRuleViolationException(sprintf(
                'Não há fator de emissão vigente para o tipo de veículo %s em %s.',
                $vehicleType->value,
                $now->format('Y-m-d'),
            ));

        $manifest->dispatch($by, $now, $vehiclePlate, $vehicleType, $factor);
        $this->manifests->save($manifest);

        return $manifest;
    }
}
