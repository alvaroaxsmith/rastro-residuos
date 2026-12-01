<?php

declare(strict_types=1);

namespace App\Domain\Manifest;

use DateTimeImmutable;

interface ManifestRepository
{
    /** Persiste o estado e acrescenta os eventos pendentes à trilha de auditoria. */
    public function save(Manifest $manifest): void;

    public function findById(string $id): ?Manifest;

    /** Próximo número sequencial do ano, ex.: 2026-000042. */
    public function nextNumber(int $year): string;

    /** @return ManifestEvent[] em ordem cronológica */
    public function history(string $manifestId): array;

    /** @return Manifest[] */
    public function receivedBetween(DateTimeImmutable $from, DateTimeImmutable $to): array;
}
