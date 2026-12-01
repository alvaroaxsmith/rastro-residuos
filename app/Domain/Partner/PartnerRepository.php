<?php

declare(strict_types=1);

namespace App\Domain\Partner;

interface PartnerRepository
{
    public function save(Partner $partner): void;

    public function findById(string $id): ?Partner;

    public function findByCnpj(Cnpj $cnpj): ?Partner;

    /** @return Partner[] */
    public function all(?PartnerRole $role = null): array;
}
