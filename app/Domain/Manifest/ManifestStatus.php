<?php

declare(strict_types=1);

namespace App\Domain\Manifest;

/**
 * Ciclo de vida de um MTR. As transições permitidas ficam aqui, num só lugar.
 */
enum ManifestStatus: string
{
    case Issued = 'emitido';
    case InTransit = 'em_transporte';
    case Received = 'recebido';
    case Cancelled = 'cancelado';

    /** @return self[] */
    public function allowedNext(): array
    {
        return match ($this) {
            self::Issued => [self::InTransit, self::Cancelled],
            self::InTransit => [self::Received],
            self::Received, self::Cancelled => [],
        };
    }

    public function canTransitionTo(self $next): bool
    {
        return in_array($next, $this->allowedNext(), true);
    }
}
