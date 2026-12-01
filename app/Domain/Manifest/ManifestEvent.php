<?php

declare(strict_types=1);

namespace App\Domain\Manifest;

use App\Domain\Shared\Actor;
use DateTimeImmutable;

final readonly class ManifestEvent
{
    public const ISSUED = 'manifesto.emitido';

    public const DISPATCHED = 'manifesto.despachado';

    public const RECEIVED = 'manifesto.recebido';

    public const CANCELLED = 'manifesto.cancelado';

    /** @param array<string, mixed> $payload */
    public function __construct(
        public string $type,
        public DateTimeImmutable $occurredAt,
        public array $payload = [],
        public ?Actor $actor = null,
    ) {}
}
