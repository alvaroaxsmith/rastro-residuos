<?php

declare(strict_types=1);

namespace App\Domain\Vehicle;

interface VehicleRepository
{
    /** @throws PlateAlreadyActiveException */
    public function save(Vehicle $vehicle): void;

    /** @return Vehicle[] */
    public function activeFleetOf(string $transporterId): array;

    public function activeInFleet(string $transporterId, string $vehicleId): ?Vehicle;

    public function activeInFleetByPlate(string $transporterId, VehiclePlate $plate): ?Vehicle;
}
