<?php

declare(strict_types=1);

namespace App\Domain\Manifest;

use App\Domain\Shared\DomainRuleViolationException;

final class InvalidTransitionException extends DomainRuleViolationException
{
    public static function between(ManifestStatus $from, ManifestStatus $to): self
    {
        return new self("Não é possível mudar o MTR de '{$from->value}' para '{$to->value}'.");
    }
}
