<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent\Models;

use Illuminate\Database\Eloquent\Model;

class ManifestItemModel extends Model
{
    protected $table = 'manifest_items';

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = [
        'quantity_kg' => 'float',
    ];
}
