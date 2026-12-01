<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domain\Partner\PartnerRole;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Valida o formato da entrada. Regras de negócio (CNPJ válido, duplicidade)
 * ficam no domínio/caso de uso.
 */
class StorePartnerRequest extends FormRequest
{
    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'cnpj' => ['required', 'string', 'max:18'],
            'role' => ['required', Rule::enum(PartnerRole::class)],
            'hazardous_license' => ['sometimes', 'boolean'],
        ];
    }
}
