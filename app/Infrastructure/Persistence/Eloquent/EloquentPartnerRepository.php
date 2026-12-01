<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent;

use App\Domain\Partner\Cnpj;
use App\Domain\Partner\Partner;
use App\Domain\Partner\PartnerRepository;
use App\Domain\Partner\PartnerRole;
use App\Infrastructure\Persistence\Eloquent\Models\PartnerModel;

final class EloquentPartnerRepository implements PartnerRepository
{
    public function save(Partner $partner): void
    {
        PartnerModel::query()->updateOrCreate(['id' => $partner->id], [
            'name' => $partner->name,
            'cnpj' => $partner->cnpj->value,
            'role' => $partner->role->value,
            'hazardous_license' => $partner->hazardousLicense,
        ]);
    }

    public function findById(string $id): ?Partner
    {
        $model = PartnerModel::query()->find($id);

        return $model ? $this->toDomain($model) : null;
    }

    public function findByCnpj(Cnpj $cnpj): ?Partner
    {
        $model = PartnerModel::query()->where('cnpj', $cnpj->value)->first();

        return $model ? $this->toDomain($model) : null;
    }

    public function all(?PartnerRole $role = null): array
    {
        return PartnerModel::query()
            ->when($role, fn ($q) => $q->where('role', $role->value))
            ->orderBy('name')
            ->get()
            ->map(fn (PartnerModel $m) => $this->toDomain($m))
            ->all();
    }

    private function toDomain(PartnerModel $model): Partner
    {
        return new Partner(
            id: $model->id,
            name: $model->name,
            cnpj: Cnpj::fromString($model->cnpj),
            role: PartnerRole::from($model->role),
            hazardousLicense: $model->hazardous_license,
        );
    }
}
