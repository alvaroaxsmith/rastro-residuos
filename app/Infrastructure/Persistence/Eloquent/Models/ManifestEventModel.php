<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Trilha de auditoria: somente inserção. Alterar ou apagar um evento é bloqueado.
 */
class ManifestEventModel extends Model
{
    protected $table = 'manifest_events';

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = [
        'payload' => 'array',
        'occurred_at' => 'immutable_datetime',
    ];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Eventos de auditoria não podem ser alterados.'));
        static::deleting(fn () => throw new LogicException('Eventos de auditoria não podem ser apagados.'));
    }
}
