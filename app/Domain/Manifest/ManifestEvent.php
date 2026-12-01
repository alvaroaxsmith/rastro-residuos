<?php

declare(strict_types=1);

namespace App\Domain\Manifest;

use DateTimeImmutable;

/**
 * Fato ocorrido com o MTR. Os eventos são gravados apenas por inserção
 * (append-only) e formam a trilha de auditoria do manifesto.
 */
final class ManifestEvent
{
    public const ISSUED = 'manifesto.emitido';

    public const DISPATCHED = 'manifesto.despachado';

    public const RECEIVED = 'manifesto.recebido';

    public const CANCELLED = 'manifesto.cancelado';

    /** @param array<string, mixed> $payload */
    public function __construct(
        public readonly string $type,
        public readonly DateTimeImmutable $occurredAt,
        public readonly array $payload = [],
    ) {}
}
