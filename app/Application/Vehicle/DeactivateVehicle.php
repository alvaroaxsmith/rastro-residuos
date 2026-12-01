<?php

declare(strict_types=1);

namespace App\Application\Vehicle;

use App\Application\Shared\Clock;
use App\Application\Shared\NotFoundException;
use App\Domain\Shared\Actor;
use App\Domain\Vehicle\VehicleRepository;

final readonly class DeactivateVehicle
{
    public function __construct(
        private VehicleRepository $vehicles,
        private Clock $clock,
    ) {}

    public function handle(Actor $by, string $vehicleId): void
    {
        $vehicle = $this->vehicles->activeInFleet($by->partnerId, $vehicleId)
            ?? throw NotFoundException::resource('Veículo', $vehicleId);

        $vehicle->deactivate($by, $this->clock->now());
        $this->vehicles->save($vehicle);
    }
}
