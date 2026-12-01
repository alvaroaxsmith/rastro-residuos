<?php

declare(strict_types=1);

namespace App\Domain\Emission;

use App\Domain\Shared\DomainRuleViolationException;
use DateTimeImmutable;

/**
 * Fator de emissão do transporte rodoviário, em kg CO2e por tonelada-quilômetro,
 * com a fonte e a vigência de onde veio. Imutável: uma revisão da fonte é um
 * novo fator com outro `validFrom` (ver ADR 0004).
 */
final readonly class EmissionFactor
{
    /** Fator único e ilustrativo usado antes dos fatores versionados. */
    public const LEGACY_SOURCE = 'legado-ilustrativo';

    public function __construct(
        public string $id,
        public ?VehicleType $vehicleType,
        public Fuel $fuel,
        public float $wttKgCo2ePerTkm,
        public float $ttwKgCo2ePerTkm,
        public string $source,
        public string $sourceVersion,
        public string $sourceReference,
        public DateTimeImmutable $validFrom,
    ) {
        if ($ttwKgCo2ePerTkm <= 0) {
            throw new DomainRuleViolationException('O fator de escapamento (TTW) deve ser maior que zero.');
        }

        if ($wttKgCo2ePerTkm < 0) {
            throw new DomainRuleViolationException('O fator de produção do combustível (WTT) não pode ser negativo.');
        }
    }

    public function emissionsFor(float $weightKg, float $distanceKm): TransportEmissions
    {
        $tonneKm = ($weightKg / 1000) * $distanceKm;

        return TransportEmissions::rounded(
            $tonneKm * $this->wttKgCo2ePerTkm,
            $tonneKm * $this->ttwKgCo2ePerTkm,
        );
    }

    public function isLegacy(): bool
    {
        return $this->source === self::LEGACY_SOURCE;
    }
}
