<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent;

use App\Domain\Emission\EmissionFactor;
use App\Domain\Emission\EmissionFactorRepository;
use App\Domain\Emission\Fuel;
use App\Domain\Emission\VehicleType;
use App\Infrastructure\Persistence\Eloquent\Models\EmissionFactorModel;
use DateTimeImmutable;

final class EloquentEmissionFactorRepository implements EmissionFactorRepository
{
    public function effectiveFor(VehicleType $vehicleType, DateTimeImmutable $at): ?EmissionFactor
    {
        $model = EmissionFactorModel::query()
            ->where('vehicle_type', $vehicleType->value)
            ->where('fuel', Fuel::Diesel->value)
            ->whereDate('valid_from', '<=', $at->format('Y-m-d'))
            ->orderByDesc('valid_from')
            ->first();

        return $model ? self::toDomain($model) : null;
    }

    public function effectiveAt(DateTimeImmutable $at): array
    {
        $latestByType = [];

        $models = EmissionFactorModel::query()
            ->whereNotNull('vehicle_type')
            ->whereDate('valid_from', '<=', $at->format('Y-m-d'))
            ->orderBy('valid_from')
            ->get();

        foreach ($models as $model) {
            // Ordenado por valid_from: o último de cada tipo é o vigente.
            $latestByType[$model->vehicle_type.'|'.$model->fuel] = self::toDomain($model);
        }

        return array_values($latestByType);
    }

    public function findById(string $id): ?EmissionFactor
    {
        $model = EmissionFactorModel::query()->find($id);

        return $model ? self::toDomain($model) : null;
    }

    public static function toDomain(EmissionFactorModel $model): EmissionFactor
    {
        return new EmissionFactor(
            id: $model->id,
            vehicleType: $model->vehicle_type !== null ? VehicleType::from($model->vehicle_type) : null,
            fuel: Fuel::from($model->fuel),
            wttKgCo2ePerTkm: $model->wtt_kg_co2e_per_tkm,
            ttwKgCo2ePerTkm: $model->ttw_kg_co2e_per_tkm,
            source: $model->source,
            sourceVersion: $model->source_version,
            sourceReference: $model->source_reference,
            validFrom: $model->valid_from,
        );
    }
}
