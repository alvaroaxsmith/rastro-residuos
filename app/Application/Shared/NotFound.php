<?php

namespace App\Application\Shared;

/** Recurso inexistente. Mapeado para HTTP 404. */
final class NotFound extends \RuntimeException
{
    public static function resource(string $what, string $id): self
    {
        return new self("{$what} não encontrado: {$id}");
    }
}
