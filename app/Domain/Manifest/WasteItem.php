<?php

declare(strict_types=1);

namespace App\Domain\Manifest;

use App\Domain\Shared\DomainRuleViolationException;

/**
 * Um resíduo declarado no manifesto.
 *
 * O código segue a Lista Brasileira de Resíduos (IBAMA), no formato
 * "XX YY ZZ"; códigos terminados em "*" indicam resíduo perigoso.
 */
final readonly class WasteItem
{
    public function __construct(
        public string $ibamaCode,
        public string $description,
        public WasteClass $class,
        public float $quantityKg,
    ) {
        if (! preg_match('/^\d{2} \d{2} \d{2}\*?$/', $ibamaCode)) {
            throw new DomainRuleViolationException("Código IBAMA inválido: {$ibamaCode}. Use o formato '15 01 10' ou '15 01 10*'.");
        }

        if (str_ends_with($ibamaCode, '*') && ! $class->isHazardous()) {
            throw new DomainRuleViolationException("O código {$ibamaCode} indica resíduo perigoso e deve ser Classe I.");
        }

        if ($quantityKg <= 0) {
            throw new DomainRuleViolationException('A quantidade do resíduo deve ser maior que zero.');
        }

        if (trim($description) === '') {
            throw new DomainRuleViolationException('A descrição do resíduo é obrigatória.');
        }
    }
}
