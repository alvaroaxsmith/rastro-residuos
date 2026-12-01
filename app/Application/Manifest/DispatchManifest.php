<?php

declare(strict_types=1);

namespace App\Application\Manifest;

use App\Application\Shared\Clock;
use App\Domain\Emission\EmissionFactorRepository;
use App\Domain\Manifest\Manifest;
use App\Domain\Manifest\ManifestRepository;
use App\Domain\Manifest\ManifestTransition;
use App\Domain\Shared\Actor;
use App\Domain\Shared\DomainRuleViolationException;
use App\Domain\Vehicle\VehiclePlate;
use App\Domain\Vehicle\VehicleRepository;

final readonly class DispatchManifest
{
    public function __construct(
        private ManifestRepository $manifests,
        private VisibleManifests $visible,
        private VehicleRepository $vehicles,
        private EmissionFactorRepository $emissionFactors,
        private Clock $clock,
    ) {}

    public function handle(Actor $by, string $manifestId, string $vehiclePlate): Manifest
    {
        $manifest = $this->visible->get($by, $manifestId);
        $manifest->assertAllowed(ManifestTransition::Dispatch, $by);

        $plate = VehiclePlate::fromString($vehiclePlate);
        $vehicle = $this->vehicles->activeInFleetByPlate($manifest->transporterId, $plate)
            ?? throw new DomainRuleViolationException("A placa {$plate->value} não está na frota ativa do transportador do MTR.");

        $now = $this->clock->now();
        $factor = $this->emissionFactors->effectiveFor($vehicle->type, $now)
            ?? throw new DomainRuleViolationException(sprintf(
                'Não há fator de emissão vigente para o tipo de veículo %s em %s.',
                $vehicle->type->value,
                $now->format('Y-m-d'),
            ));

        $manifest->dispatch($by, $now, $vehicle, $factor);
        $this->manifests->save($manifest);

        return $manifest;
    }
}
