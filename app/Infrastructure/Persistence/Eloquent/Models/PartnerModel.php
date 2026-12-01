<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Modelo de persistência. Não contém regra de negócio: as regras vivem em App\Domain.
 */
class PartnerModel extends Model
{
    protected $table = 'partners';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $casts = [
        'hazardous_license' => 'boolean',
    ];
}
