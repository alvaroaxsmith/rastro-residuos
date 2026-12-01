<?php

declare(strict_types=1);

/*
| Mensagens de validação em português para as regras que a API usa.
| Base: `php artisan lang:publish` (lang/en/validation.php do Laravel).
| Regras ausentes aqui caem no fallback em inglês do framework.
*/

return [
    'after_or_equal' => 'O campo :attribute deve ser uma data igual ou posterior a :date.',
    'array' => 'O campo :attribute deve ser uma lista.',
    'confirmed' => 'A confirmação de :attribute não confere.',
    'current_password' => 'A senha atual está incorreta.',
    'boolean' => 'O campo :attribute deve ser verdadeiro ou falso.',
    'date' => 'O campo :attribute deve ser uma data válida.',
    'email' => 'O campo :attribute deve ser um e-mail válido.',
    'enum' => 'O valor selecionado para :attribute é inválido.',
    'gt' => [
        'array' => 'O campo :attribute deve ter mais de :value itens.',
        'file' => 'O campo :attribute deve ter mais de :value kilobytes.',
        'numeric' => 'O campo :attribute deve ser maior que :value.',
        'string' => 'O campo :attribute deve ter mais de :value caracteres.',
    ],
    'max' => [
        'array' => 'O campo :attribute não pode ter mais de :max itens.',
        'file' => 'O campo :attribute não pode ter mais de :max kilobytes.',
        'numeric' => 'O campo :attribute não pode ser maior que :max.',
        'string' => 'O campo :attribute não pode ter mais de :max caracteres.',
    ],
    'min' => [
        'array' => 'O campo :attribute deve ter pelo menos :min itens.',
        'file' => 'O campo :attribute deve ter pelo menos :min kilobytes.',
        'numeric' => 'O campo :attribute deve ser pelo menos :min.',
        'string' => 'O campo :attribute deve ter pelo menos :min caracteres.',
    ],
    'numeric' => 'O campo :attribute deve ser um número.',
    'required' => 'O campo :attribute é obrigatório.',
    'string' => 'O campo :attribute deve ser um texto.',
    'uuid' => 'O campo :attribute deve ser um UUID válido.',

    'attributes' => [
        // Autenticação
        'email' => 'e-mail',
        'password' => 'senha',
        'current_password' => 'senha atual',
        'device_name' => 'nome do dispositivo',

        // Empresas
        'name' => 'nome',
        'cnpj' => 'CNPJ',
        'role' => 'papel',
        'hazardous_license' => 'licença para perigosos',

        // MTR
        'generator_id' => 'gerador',
        'transporter_id' => 'transportador',
        'receiver_id' => 'destinador',
        'distance_km' => 'distância (km)',
        'items' => 'itens',
        'items.*.ibama_code' => 'código IBAMA',
        'items.*.description' => 'descrição do resíduo',
        'items.*.class' => 'classe do resíduo',
        'items.*.quantity_kg' => 'quantidade (kg)',
        'vehicle_plate' => 'placa do veículo',
        'vehicle_type' => 'tipo de veículo',
        'received_weight_kg' => 'peso recebido (kg)',
        'reason' => 'motivo',

        // Relatório
        'from' => 'data inicial',
        'to' => 'data final',

        // Fatores de emissão
        'at' => 'data de referência',
    ],
];
