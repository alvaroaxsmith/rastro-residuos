<?php

declare(strict_types=1);

namespace App\Application\Shared;

interface IdGenerator
{
    public function generate(): string;
}
