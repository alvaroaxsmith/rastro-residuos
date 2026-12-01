<?php

declare(strict_types=1);

namespace App\Domain\Manifest;

use App\Domain\Shared\DomainRuleViolationException;

/**
 * Estima as emissões do transporte de um MTR (escopo 3, categoria 4/9 do
 * GHG Protocol) pelo método de distância: toneladas × km × fator.
 */
final readonly class TransportEmissionCalculator
{
    public function __construct(private float $factorKgCo2ePerTonKm)
    {
        if ($factorKgCo2ePerTonKm <= 0) {
            throw new DomainRuleViolationException('O fator de emissão deve ser maior que zero.');
        }
    }

    /** @return float kg CO2e */
    public function forManifest(Manifest $manifest): float
    {
        $weightKg = $manifest->receivedWeightKg() ?? $manifest->totalWeightKg();

        return round(($weightKg / 1000) * $manifest->distanceKm * $this->factorKgCo2ePerTonKm, 3);
    }
}
