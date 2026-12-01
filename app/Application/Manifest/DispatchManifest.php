<?php

declare(strict_types=1);

namespace App\Application\Manifest;

use App\Application\Shared\Clock;
use App\Application\Shared\NotFoundException;
use App\Domain\Emission\EmissionFactorRepository;
use App\Domain\Emission\VehicleType;
use App\Domain\Manifest\Manifest;
use App\Domain\Manifest\ManifestRepository;
use App\Domain\Shared\DomainRuleViolationException;

/**
 * Despacha o MTR: registra a placa e o tipo do veículo, congela o fator de
 * emissão vigente na data e inicia o transporte.
 */
final readonly class DispatchManifest
{
    public function __construct(
        private ManifestRepository $manifests,
        private EmissionFactorRepository $emissionFactors,
        private Clock $clock,
    ) {}

    public function handle(string $manifestId, string $vehiclePlate, VehicleType $vehicleType): Manifest
    {
        $manifest = $this->manifests->findById($manifestId)
            ?? throw NotFoundException::resource('MTR', $manifestId);

        $now = $this->clock->now();
        $factor = $this->emissionFactors->effectiveFor($vehicleType, $now)
            ?? throw new DomainRuleViolationException(sprintf(
                'Não há fator de emissão vigente para o tipo de veículo %s em %s.',
                $vehicleType->value,
                $now->format('Y-m-d'),
            ));

        $manifest->dispatch($now, $vehiclePlate, $vehicleType, $factor);
        $this->manifests->save($manifest);

        return $manifest;
    }
}
