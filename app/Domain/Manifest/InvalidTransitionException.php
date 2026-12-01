<?php

declare(strict_types=1);

namespace App\Domain\Manifest;

use App\Domain\Shared\DomainRuleViolationException;

final class InvalidTransitionException extends DomainRuleViolationException
{
    public static function of(ManifestTransition $transition, ManifestStatus $current): self
    {
        return new self("Não é possível mudar o MTR de '{$current->value}' para '{$transition->target()->value}'.");
    }
}
