<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Vehicle\Vehicle;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property Vehicle $resource */
class VehicleResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource->id,
            'vehicle_plate' => $this->resource->plate->value,
            'vehicle_type' => $this->resource->type->value,
            'fuel' => $this->resource->fuel->value,
            'registered_at' => $this->resource->registeredAt->format(DATE_ATOM),
        ];
    }
}
