<?php

declare(strict_types=1);

namespace App\Domain\Vehicle;

use App\Domain\Emission\Fuel;
use App\Domain\Emission\VehicleType;
use App\Domain\Partner\Partner;
use App\Domain\Partner\PartnerRole;
use App\Domain\Shared\ActionNotAllowedException;
use App\Domain\Shared\Actor;
use DateTimeImmutable;

final class Vehicle
{
    private function __construct(
        public readonly string $id,
        public readonly string $transporterId,
        public readonly VehiclePlate $plate,
        public readonly VehicleType $type,
        public readonly Fuel $fuel,
        public readonly DateTimeImmutable $registeredAt,
        private ?DateTimeImmutable $deactivatedAt,
    ) {}

    public static function register(
        string $id,
        Partner $transporter,
        string $plate,
        VehicleType $type,
        Fuel $fuel,
        DateTimeImmutable $at,
    ): self {
        if ($transporter->role !== PartnerRole::Transporter) {
            throw ActionNotAllowedException::because('Só transportadores cadastram veículos.');
        }

        return new self($id, $transporter->id, VehiclePlate::fromString($plate), $type, $fuel, $at, null);
    }

    public static function reconstitute(
        string $id,
        string $transporterId,
        VehiclePlate $plate,
        VehicleType $type,
        Fuel $fuel,
        DateTimeImmutable $registeredAt,
        ?DateTimeImmutable $deactivatedAt,
    ): self {
        return new self($id, $transporterId, $plate, $type, $fuel, $registeredAt, $deactivatedAt);
    }

    public function deactivate(Actor $by, DateTimeImmutable $at): void
    {
        if ($by->partnerId !== $this->transporterId) {
            throw ActionNotAllowedException::because('Só o transportador dono do veículo pode desativá-lo.');
        }

        $this->deactivatedAt ??= $at;
    }

    public function isActive(): bool
    {
        return $this->deactivatedAt === null;
    }

    public function deactivatedAt(): ?DateTimeImmutable
    {
        return $this->deactivatedAt;
    }
}
