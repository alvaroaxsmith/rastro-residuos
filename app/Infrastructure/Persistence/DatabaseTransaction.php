<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Application\Shared\Transaction;
use Illuminate\Support\Facades\DB;

final class DatabaseTransaction implements Transaction
{
    public function run(callable $work): mixed
    {
        return DB::transaction($work(...));
    }
}
