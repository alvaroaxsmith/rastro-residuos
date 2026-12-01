<?php

declare(strict_types=1);

namespace App\Domain\Manifest;

use DomainException;

final class InconsistentManifestStateException extends DomainException
{
    public static function of(string $manifestId, ManifestStatus $status): self
    {
        return new self("Os dados gravados do MTR {$manifestId} não correspondem ao status '{$status->value}'.");
    }
}
