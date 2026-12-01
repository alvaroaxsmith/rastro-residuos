<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Emission\EmissionFactor;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property EmissionFactor $resource
 */
class EmissionFactorResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $f = $this->resource;

        return [
            'vehicle_type' => $f->vehicleType?->value,
            'fuel' => $f->fuel->value,
            'source' => $f->source,
            'source_version' => $f->sourceVersion,
            'source_reference' => $f->sourceReference,
            'wtt_kg_co2e_per_tkm' => $f->wttKgCo2ePerTkm,
            'ttw_kg_co2e_per_tkm' => $f->ttwKgCo2ePerTkm,
            'valid_from' => $f->validFrom->format('Y-m-d'),
        ];
    }
}
