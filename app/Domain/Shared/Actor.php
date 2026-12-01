<?php

declare(strict_types=1);

namespace App\Domain\Shared;

final readonly class Actor
{
    public function __construct(
        public string $partnerId,
        public string $userId,
    ) {}
}
