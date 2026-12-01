<?php

declare(strict_types=1);

namespace App\Domain\Manifest;

use DateTimeImmutable;

interface ManifestRepository
{
    public function save(Manifest $manifest): void;

    public function findById(string $id): ?Manifest;

    public function reserveNumber(int $year): string;

    /** @return ManifestEvent[] */
    public function history(string $manifestId): array;

    /** @return Manifest[] */
    public function receivedBetween(DateTimeImmutable $from, DateTimeImmutable $to, string $generatorId): array;
}
