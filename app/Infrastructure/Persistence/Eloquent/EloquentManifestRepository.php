<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent;

use App\Domain\Emission\TransportEmissions;
use App\Domain\Manifest\Dispatch;
use App\Domain\Manifest\Manifest;
use App\Domain\Manifest\ManifestChangedConcurrentlyException;
use App\Domain\Manifest\ManifestEvent;
use App\Domain\Manifest\ManifestRepository;
use App\Domain\Manifest\ManifestStatus;
use App\Domain\Manifest\Receipt;
use App\Domain\Manifest\WasteClass;
use App\Domain\Manifest\WasteItem;
use App\Domain\Shared\Actor;
use App\Infrastructure\Persistence\Eloquent\Models\ManifestEventModel;
use App\Infrastructure\Persistence\Eloquent\Models\ManifestItemModel;
use App\Infrastructure\Persistence\Eloquent\Models\ManifestModel;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

final class EloquentManifestRepository implements ManifestRepository
{
    public function save(Manifest $manifest): void
    {
        DB::transaction(function () use ($manifest): void {
            $events = $manifest->releaseEvents();
            $expectedVersion = $manifest->version() - count($events);
            $columns = $this->columns($manifest);

            if ($expectedVersion === 0) {
                ManifestModel::query()->create(['id' => $manifest->id, ...$columns]);
                $this->insertItems($manifest);
            } else {
                $updated = ManifestModel::query()
                    ->whereKey($manifest->id)
                    ->where('version', $expectedVersion)
                    ->update($columns);

                if ($updated === 0) {
                    throw ManifestChangedConcurrentlyException::detected();
                }
            }

            foreach ($events as $event) {
                ManifestEventModel::query()->create([
                    'manifest_id' => $manifest->id,
                    'type' => $event->type,
                    'payload' => $event->payload,
                    'occurred_at' => $event->occurredAt,
                    'actor_partner_id' => $event->actor?->partnerId,
                    'actor_user_id' => $event->actor?->userId,
                ]);
            }
        });
    }

    public function findById(string $id): ?Manifest
    {
        $model = ManifestModel::query()->with(['items', 'emissionFactor'])->find($id);

        return $model ? $this->toDomain($model) : null;
    }

    public function reserveNumber(int $year): string
    {
        DB::table('manifest_number_sequences')->upsert(
            ['year' => $year, 'last_number' => 1],
            ['year'],
            ['last_number' => DB::raw('last_number + 1')],
        );

        $number = (int) DB::table('manifest_number_sequences')->where('year', $year)->value('last_number');

        return sprintf('%d-%06d', $year, $number);
    }

    public function history(string $manifestId): array
    {
        return ManifestEventModel::query()
            ->where('manifest_id', $manifestId)
            ->orderBy('occurred_at')
            ->orderBy('id')
            ->get()
            ->map(fn (ManifestEventModel $e) => new ManifestEvent(
                $e->type,
                $e->occurred_at,
                $e->payload ?? [],
                $e->actor_partner_id !== null && $e->actor_user_id !== null ? new Actor($e->actor_partner_id, $e->actor_user_id) : null,
            ))
            ->all();
    }

    public function receivedBetween(DateTimeImmutable $from, DateTimeImmutable $to, string $generatorId): array
    {
        return ManifestModel::query()
            ->with(['items', 'emissionFactor'])
            ->where('generator_id', $generatorId)
            ->where('status', ManifestStatus::Received->value)
            ->whereBetween('received_at', [$from, $to])
            ->get()
            ->map(fn (ManifestModel $m) => $this->toDomain($m))
            ->all();
    }

    /** @return array<string, mixed> */
    private function columns(Manifest $manifest): array
    {
        return [
            'number' => $manifest->number,
            'generator_id' => $manifest->generatorId,
            'transporter_id' => $manifest->transporterId,
            'receiver_id' => $manifest->receiverId,
            'status' => $manifest->status()->value,
            'version' => $manifest->version(),
            'distance_km' => $manifest->distanceKm,
            'issued_at' => $manifest->issuedAt,
            'dispatched_at' => $manifest->dispatchedAt(),
            'vehicle_plate' => $manifest->vehiclePlate(),
            'vehicle_id' => $manifest->vehicleId(),
            'received_at' => $manifest->receivedAt(),
            'received_weight_kg' => $manifest->receivedWeightKg(),
            'cancellation_reason' => $manifest->cancellationReason(),
            'vehicle_type' => $manifest->vehicleType()?->value,
            'emission_factor_id' => $manifest->emissionFactor()?->id,
            'emissions_wtt_kg_co2e' => $manifest->emissionsAreFinal() ? $manifest->transportEmissions()?->wttKgCo2e : null,
            'emissions_ttw_kg_co2e' => $manifest->emissionsAreFinal() ? $manifest->transportEmissions()?->ttwKgCo2e : null,
        ];
    }

    private function insertItems(Manifest $manifest): void
    {
        foreach ($manifest->items as $item) {
            ManifestItemModel::query()->create([
                'manifest_id' => $manifest->id,
                'ibama_code' => $item->ibamaCode,
                'description' => $item->description,
                'waste_class' => $item->class->value,
                'quantity_kg' => $item->quantityKg,
            ]);
        }
    }

    private function toDomain(ManifestModel $model): Manifest
    {
        return Manifest::reconstitute(
            id: $model->id,
            number: $model->number,
            generatorId: $model->generator_id,
            transporterId: $model->transporter_id,
            receiverId: $model->receiver_id,
            items: $model->items->map(fn (ManifestItemModel $i) => new WasteItem(
                ibamaCode: $i->ibama_code,
                description: $i->description,
                class: WasteClass::from($i->waste_class),
                quantityKg: $i->quantity_kg,
            ))->all(),
            distanceKm: $model->distance_km,
            issuedAt: $model->issued_at,
            status: ManifestStatus::from($model->status),
            version: $model->version,
            dispatch: $model->dispatched_at !== null && $model->vehicle_plate !== null && $model->emissionFactor !== null
                ? new Dispatch(
                    $model->dispatched_at,
                    $model->vehicle_plate,
                    EloquentEmissionFactorRepository::toDomain($model->emissionFactor),
                    $model->vehicle_id,
                )
                : null,
            receipt: $model->received_at !== null && $model->received_weight_kg !== null
                && $model->emissions_wtt_kg_co2e !== null && $model->emissions_ttw_kg_co2e !== null
                ? new Receipt(
                    $model->received_at,
                    $model->received_weight_kg,
                    new TransportEmissions($model->emissions_wtt_kg_co2e, $model->emissions_ttw_kg_co2e),
                )
                : null,
            cancellationReason: $model->cancellation_reason,
        );
    }
}
