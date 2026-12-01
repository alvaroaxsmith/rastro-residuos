<?php

declare(strict_types=1);

use App\Infrastructure\Persistence\Eloquent\Models\UserModel;

// Só o que difere do padrão do framework: o model de usuário fica na
// infraestrutura. O Laravel mescla este arquivo com a configuração padrão.
return [
    'providers' => [
        'users' => [
            'driver' => 'eloquent',
            'model' => UserModel::class,
        ],
    ],
];
