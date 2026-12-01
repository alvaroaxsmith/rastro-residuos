<?php

declare(strict_types=1);

namespace App\Domain\Manifest;

use App\Domain\Emission\TransportEmissions;
use DateTimeImmutable;

final readonly class Receipt
{
    public function __construct(
        public DateTimeImmutable $at,
        public float $weightKg,
        public TransportEmissions $emissions,
    ) {}
}
