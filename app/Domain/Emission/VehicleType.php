<?php

declare(strict_types=1);

namespace App\Domain\Emission;

enum VehicleType: string
{
    case Vuc = 'vuc';
    case Toco = 'toco';
    case Truck = 'truck';
    case Carreta = 'carreta';
    case Bitrem = 'bitrem';
    case Rodotrem = 'rodotrem';
}
