<?php

declare(strict_types=1);

namespace App\Domain\Manifest;

enum WasteClass: string
{
    case Hazardous = 'I';
    case NonInertNonHazardous = 'IIA';
    case InertNonHazardous = 'IIB';

    public function isHazardous(): bool
    {
        return $this === self::Hazardous;
    }
}
