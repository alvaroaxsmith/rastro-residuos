<?php

declare(strict_types=1);

namespace App\Application\Partner;

use App\Application\Shared\IdGenerator;
use App\Domain\Partner\Cnpj;
use App\Domain\Partner\Partner;
use App\Domain\Partner\PartnerRepository;
use App\Domain\Partner\PartnerRole;
use App\Domain\Shared\DomainRuleViolation;

final class RegisterPartner
{
    public function __construct(
        private readonly PartnerRepository $partners,
        private readonly IdGenerator $ids,
    ) {}

    public function handle(string $name, string $cnpj, PartnerRole $role, bool $hazardousLicense): Partner
    {
        $cnpj = Cnpj::fromString($cnpj);

        if ($this->partners->findByCnpj($cnpj) !== null) {
            throw new DomainRuleViolation("CNPJ {$cnpj->formatted()} já está cadastrado.");
        }

        $partner = new Partner($this->ids->generate(), trim($name), $cnpj, $role, $hazardousLicense);
        $this->partners->save($partner);

        return $partner;
    }
}
