<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

/**
 * Usuário que se autentica na API. Pertence a uma empresa (partner) e age em
 * nome dela. O domínio não conhece usuários: recebe só o ator (ADR 0005).
 *
 * @property string $id
 * @property string $partner_id
 * @property string $name
 * @property string $email
 * @property string $password
 */
class UserModel extends Authenticatable
{
    use HasApiTokens;

    protected $table = 'users';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $hidden = ['password'];

    protected $casts = [
        'password' => 'hashed',
    ];

    /** @return BelongsTo<PartnerModel, $this> */
    public function partner(): BelongsTo
    {
        return $this->belongsTo(PartnerModel::class, 'partner_id');
    }
}
