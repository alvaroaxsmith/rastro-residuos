<?php

declare(strict_types=1);

namespace App\Domain\Manifest;

enum ManifestStatus: string
{
    case Issued = 'emitido';
    case InTransit = 'em_transporte';
    case Received = 'recebido';
    case Cancelled = 'cancelado';
}
