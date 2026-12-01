<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Partner\Partner;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property Partner $resource
 */
class PartnerResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $p = $this->resource;

        return [
            'id' => $p->id,
            'name' => $p->name,
            'cnpj' => $p->cnpj->formatted(),
            'role' => $p->role->value,
            'hazardous_license' => $p->hazardousLicense,
        ];
    }
}
