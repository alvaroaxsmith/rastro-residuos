<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ManifestModel extends Model
{
    protected $table = 'manifests';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $casts = [
        'distance_km' => 'float',
        'received_weight_kg' => 'float',
        'issued_at' => 'immutable_datetime',
        'dispatched_at' => 'immutable_datetime',
        'received_at' => 'immutable_datetime',
    ];

    /** @return HasMany<ManifestItemModel, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(ManifestItemModel::class, 'manifest_id');
    }

    /** @return HasMany<ManifestEventModel, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(ManifestEventModel::class, 'manifest_id');
    }
}
