<?php

declare(strict_types=1);

namespace App\Domain\Partner;

use App\Domain\Shared\DomainRuleViolation;

/**
 * Empresa participante (gerador, transportador ou destinador).
 */
final readonly class Partner
{
    public function __construct(
        public string $id,
        public string $name,
        public Cnpj $cnpj,
        public PartnerRole $role,
        public bool $hazardousLicense = false,
    ) {
        if (trim($name) === '') {
            throw new DomainRuleViolation('Nome da empresa é obrigatório.');
        }
    }

    public function mustHaveRole(PartnerRole $expected): void
    {
        if ($this->role !== $expected) {
            throw new DomainRuleViolation(sprintf(
                'A empresa %s está cadastrada como %s, mas foi informada como %s.',
                $this->name,
                $this->role->value,
                $expected->value,
            ));
        }
    }
}
