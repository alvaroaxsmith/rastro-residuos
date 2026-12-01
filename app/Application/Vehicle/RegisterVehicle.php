<?php

declare(strict_types=1);

namespace App\Application\Vehicle;

use App\Application\Shared\Clock;
use App\Application\Shared\IdGenerator;
use App\Application\Shared\NotFoundException;
use App\Domain\Emission\Fuel;
use App\Domain\Emission\VehicleType;
use App\Domain\Partner\PartnerRepository;
use App\Domain\Shared\Actor;
use App\Domain\Vehicle\Vehicle;
use App\Domain\Vehicle\VehicleRepository;

final readonly class RegisterVehicle
{
    public function __construct(
        private VehicleRepository $vehicles,
        private PartnerRepository $partners,
        private IdGenerator $ids,
        private Clock $clock,
    ) {}

    public function handle(Actor $by, string $plate, VehicleType $type, Fuel $fuel): Vehicle
    {
        $company = $this->partners->findById($by->partnerId)
            ?? throw NotFoundException::resource('Empresa', $by->partnerId);

        $vehicle = Vehicle::register($this->ids->generate(), $company, $plate, $type, $fuel, $this->clock->now());
        $this->vehicles->save($vehicle);

        return $vehicle;
    }
}
