<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ReceiveManifestRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'received_weight_kg' => ['required', 'numeric', 'gt:0'],
        ];
    }
}
