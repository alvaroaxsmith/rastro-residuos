<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Manifest\Manifest;
use App\Domain\Manifest\ManifestTransition;
use App\Domain\Manifest\WasteItem;
use App\Domain\Shared\Actor;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property Manifest $resource */
class ManifestResource extends JsonResource
{
    public function __construct(Manifest $manifest, private readonly Actor $viewer)
    {
        parent::__construct($manifest);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $m = $this->resource;

        return [
            'id' => $m->id,
            'number' => $m->number,
            'status' => $m->status()->value,
            'generator_id' => $m->generatorId,
            'transporter_id' => $m->transporterId,
            'receiver_id' => $m->receiverId,
            'distance_km' => $m->distanceKm,
            'total_weight_kg' => $m->totalWeightKg(),
            'items' => array_map(fn (WasteItem $i) => [
                'ibama_code' => $i->ibamaCode,
                'description' => $i->description,
                'class' => $i->class->value,
                'hazardous' => $i->class->isHazardous(),
                'quantity_kg' => $i->quantityKg,
            ], $m->items),
            'issued_at' => $m->issuedAt->format(DATE_ATOM),
            'dispatched_at' => $m->dispatchedAt()?->format(DATE_ATOM),
            'vehicle_plate' => $m->vehiclePlate(),
            'vehicle_id' => $m->vehicleId(),
            'received_at' => $m->receivedAt()?->format(DATE_ATOM),
            'received_weight_kg' => $m->receivedWeightKg(),
            'weight_divergence_pct' => round($m->weightDivergence() * 100, 2),
            'cancellation_reason' => $m->cancellationReason(),
            'vehicle_type' => $m->vehicleType()?->value,
            'transport_emissions' => $this->transportEmissions($m),
            'available_actions' => array_map(fn (ManifestTransition $t) => match ($t) {
                ManifestTransition::Dispatch => 'dispatch',
                ManifestTransition::Receive => 'receive',
                ManifestTransition::Cancel => 'cancel',
            }, $m->availableTransitionsFor($this->viewer)),
        ];
    }

    /** @return array<string, mixed>|null */
    private function transportEmissions(Manifest $m): ?array
    {
        $emissions = $m->transportEmissions();
        $factor = $m->emissionFactor();

        if ($emissions === null || $factor === null) {
            return null;
        }

        return [
            'status' => $m->emissionsAreFinal() ? 'final' : 'estimada',
            'kg_co2e' => $emissions->totalKgCo2e(),
            'wtt_kg_co2e' => $emissions->wttKgCo2e,
            'ttw_kg_co2e' => $emissions->ttwKgCo2e,
            'factor' => EmissionFactorResource::make($factor)->resolve(),
        ];
    }
}
