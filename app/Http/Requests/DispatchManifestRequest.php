<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domain\Emission\VehicleType;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DispatchManifestRequest extends FormRequest
{
    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'vehicle_plate' => ['required', 'string', 'max:8'],
            'vehicle_type' => ['required', Rule::enum(VehicleType::class)],
        ];
    }
}
