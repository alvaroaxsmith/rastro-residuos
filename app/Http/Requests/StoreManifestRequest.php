<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domain\Manifest\WasteClass;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreManifestRequest extends FormRequest
{
    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'generator_id' => ['required', 'uuid'],
            'transporter_id' => ['required', 'uuid'],
            'receiver_id' => ['required', 'uuid'],
            'distance_km' => ['required', 'numeric', 'gt:0'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.ibama_code' => ['required', 'string', 'max:10'],
            'items.*.description' => ['required', 'string', 'max:255'],
            'items.*.class' => ['required', Rule::enum(WasteClass::class)],
            'items.*.quantity_kg' => ['required', 'numeric', 'gt:0'],
        ];
    }
}
