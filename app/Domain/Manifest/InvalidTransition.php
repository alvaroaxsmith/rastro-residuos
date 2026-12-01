<?php

declare(strict_types=1);

namespace App\Domain\Manifest;

use App\Domain\Shared\DomainRuleViolation;

/**
 * Tentativa de mudar o status do MTR fora do fluxo permitido. Mapeada para HTTP 409.
 */
final class InvalidTransition extends DomainRuleViolation
{
    public static function between(ManifestStatus $from, ManifestStatus $to): self
    {
        return new self("Não é possível mudar o MTR de '{$from->value}' para '{$to->value}'.");
    }
}
