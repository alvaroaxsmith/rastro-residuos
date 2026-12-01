<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class DispatchManifestRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'vehicle_plate' => ['required', 'string', 'max:8'],
        ];
    }
}
