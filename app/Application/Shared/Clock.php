<?php

declare(strict_types=1);

namespace App\Application\Shared;

use DateTimeImmutable;

/** Abstrai o relógio para que os casos de uso sejam testáveis. */
interface Clock
{
    public function now(): DateTimeImmutable;
}
