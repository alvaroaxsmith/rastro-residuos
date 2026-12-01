<?php

namespace App\Infrastructure\Support;

use App\Application\Shared\IdGenerator;
use Illuminate\Support\Str;

final class UuidGenerator implements IdGenerator
{
    public function generate(): string
    {
        return (string) Str::uuid7();
    }
}
