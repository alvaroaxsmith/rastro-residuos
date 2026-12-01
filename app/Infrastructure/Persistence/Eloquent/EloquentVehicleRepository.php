<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent;

use App\Domain\Emission\Fuel;
use App\Domain\Emission\VehicleType;
use App\Domain\Vehicle\PlateAlreadyActiveException;
use App\Domain\Vehicle\Vehicle;
use App\Domain\Vehicle\VehiclePlate;
use App\Domain\Vehicle\VehicleRepository;
use App\Infrastructure\Persistence\Eloquent\Models\VehicleModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;

final class EloquentVehicleRepository implements VehicleRepository
{
    public function save(Vehicle $vehicle): void
    {
        try {
            VehicleModel::query()->updateOrCreate(['id' => $vehicle->id], [
                'transporter_id' => $vehicle->transporterId,
                'plate' => $vehicle->plate->value,
                'active_plate' => $vehicle->isActive() ? $vehicle->plate->value : null,
                'vehicle_type' => $vehicle->type->value,
                'fuel' => $vehicle->fuel->value,
                'registered_at' => $vehicle->registeredAt,
                'deactivated_at' => $vehicle->deactivatedAt(),
            ]);
        } catch (UniqueConstraintViolationException) {
            throw PlateAlreadyActiveException::for($vehicle->plate);
        }
    }

    public function activeFleetOf(string $transporterId): array
    {
        return $this->activeFleet($transporterId)
            ->orderBy('plate')
            ->get()
            ->map(fn (VehicleModel $model) => $this->toDomain($model))
            ->all();
    }

    public function activeInFleet(string $transporterId, string $vehicleId): ?Vehicle
    {
        $model = $this->activeFleet($transporterId)->whereKey($vehicleId)->first();

        return $model ? $this->toDomain($model) : null;
    }

    public function activeInFleetByPlate(string $transporterId, VehiclePlate $plate): ?Vehicle
    {
        $model = $this->activeFleet($transporterId)->where('active_plate', $plate->value)->first();

        return $model ? $this->toDomain($model) : null;
    }

    /** @return Builder<VehicleModel> */
    private function activeFleet(string $transporterId): Builder
    {
        return VehicleModel::query()->where('transporter_id', $transporterId)->whereNull('deactivated_at');
    }

    private function toDomain(VehicleModel $model): Vehicle
    {
        return Vehicle::reconstitute(
            id: $model->id,
            transporterId: $model->transporter_id,
            plate: VehiclePlate::fromString($model->plate),
            type: VehicleType::from($model->vehicle_type),
            fuel: Fuel::from($model->fuel),
            registeredAt: $model->registered_at,
            deactivatedAt: $model->deactivated_at,
        );
    }
}
