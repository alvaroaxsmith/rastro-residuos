<?php

declare(strict_types=1);

namespace App\Domain\Vehicle;

use App\Domain\Shared\DomainRuleViolationException;

final readonly class VehiclePlate
{
    private function __construct(public string $value) {}

    public static function fromString(string $plate): self
    {
        $normalized = strtoupper(str_replace(['-', ' '], '', $plate));

        if (! preg_match('/^[A-Z]{3}\d[A-Z0-9]\d{2}$/', $normalized)) {
            throw new DomainRuleViolationException("Placa de veículo inválida: {$plate}.");
        }

        return new self($normalized);
    }
}
