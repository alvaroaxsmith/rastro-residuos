<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * @property string $id
 * @property ?string $vehicle_type
 * @property string $fuel
 * @property float $wtt_kg_co2e_per_tkm
 * @property float $ttw_kg_co2e_per_tkm
 * @property string $source
 * @property string $source_version
 * @property string $source_reference
 * @property CarbonImmutable $valid_from
 */
class EmissionFactorModel extends Model
{
    protected $table = 'emission_factors';

    public $incrementing = false;

    protected $keyType = 'string';

    public const UPDATED_AT = null;

    protected $guarded = [];

    protected $casts = [
        'wtt_kg_co2e_per_tkm' => 'float',
        'ttw_kg_co2e_per_tkm' => 'float',
        'valid_from' => 'immutable_date',
    ];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Fatores de emissão não podem ser alterados; insira uma nova vigência.'));
        static::deleting(fn () => throw new LogicException('Fatores de emissão não podem ser apagados.'));
    }
}
