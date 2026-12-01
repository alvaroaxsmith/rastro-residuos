<?php

declare(strict_types=1);

namespace App\Infrastructure\Support;

use App\Application\Shared\Clock;
use Carbon\CarbonImmutable;
use DateTimeImmutable;

final class SystemClock implements Clock
{
    public function now(): DateTimeImmutable
    {
        return CarbonImmutable::now();
    }
}
