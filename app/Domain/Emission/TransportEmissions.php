<?php

declare(strict_types=1);

namespace App\Domain\Emission;

final readonly class TransportEmissions
{
    public function __construct(
        public float $wttKgCo2e,
        public float $ttwKgCo2e,
    ) {}

    public static function rounded(float $wttKgCo2e, float $ttwKgCo2e): self
    {
        return new self(round($wttKgCo2e, 3), round($ttwKgCo2e, 3));
    }

    public function totalKgCo2e(): float
    {
        return round($this->wttKgCo2e + $this->ttwKgCo2e, 3);
    }
}
