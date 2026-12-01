<?php

declare(strict_types=1);

namespace App\Domain\Manifest;

use DomainException;

final class ManifestChangedConcurrentlyException extends DomainException
{
    public static function detected(): self
    {
        return new self('O MTR foi alterado por outra ação enquanto esta era processada. Consulte o MTR e tente de novo.');
    }
}
