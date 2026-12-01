<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Manifest\Manifest;
use App\Domain\Manifest\TransportEmissionCalculator;
use App\Domain\Manifest\WasteItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property Manifest $resource
 */
class ManifestResource extends JsonResource
{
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
            'received_at' => $m->receivedAt()?->format(DATE_ATOM),
            'received_weight_kg' => $m->receivedWeightKg(),
            'weight_divergence_pct' => round($m->weightDivergence() * 100, 2),
            'cancellation_reason' => $m->cancellationReason(),
            'transport_emissions_kg_co2e' => app(TransportEmissionCalculator::class)->forManifest($m),
        ];
    }
}
