<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $transporter_id
 * @property string $plate
 * @property ?string $active_plate
 * @property string $vehicle_type
 * @property string $fuel
 * @property CarbonImmutable $registered_at
 * @property ?CarbonImmutable $deactivated_at
 */
class VehicleModel extends Model
{
    protected $table = 'vehicles';

    public $incrementing = false;

    public $timestamps = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $casts = [
        'registered_at' => 'immutable_datetime',
        'deactivated_at' => 'immutable_datetime',
    ];
}
