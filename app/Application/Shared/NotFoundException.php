<?php

declare(strict_types=1);

namespace App\Application\Shared;

use RuntimeException;

final class NotFoundException extends RuntimeException
{
    public static function resource(string $what, string $id): self
    {
        return new self("{$what} não encontrado: {$id}");
    }
}
